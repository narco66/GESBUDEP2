<?php

namespace App\Services\Expenditure;

use App\Models\BankTransmission;
use App\Models\PayerAccount;
use App\Models\Payment;
use App\Models\PaymentBatch;
use App\Models\PaymentBatchItem;
use App\Models\PaymentBatchSignature;
use App\Services\Expenditure\Concerns\GeneratesDocumentReference;
use App\Services\Integration\BankConnectorFactory;
use App\Services\Workflow\SodService;
use App\Services\Workflow\WorkflowCoordinator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lots de paiement, signature/co-signature bancaire et transmission (Lot 6). Regroupe des paiements
 * validés sur un compte payeur, applique le contrôle des habilitations de signature (et la co-signature
 * obligatoire), puis transmet le lot à la banque via le connecteur (Mock/HTTP) de façon IDEMPOTENTE,
 * et confirme l'exécution à la réponse de la banque.
 */
class PaymentBatchService
{
    use GeneratesDocumentReference;

    public function __construct(
        private readonly WorkflowCoordinator $workflow,
        private readonly SodService $sod,
        private readonly BankSignatureService $signatures,
        private readonly BankConnectorFactory $connectors,
        private readonly PaymentService $payments,
    ) {}

    /**
     * Constitue un lot (brouillon) de paiements VALIDÉS d'un même exercice et d'une même devise, réglés
     * depuis un compte payeur donné. Chaque paiement ne peut appartenir qu'à un lot ouvert.
     *
     * @param  array<int, string>  $paymentIds
     */
    public function createBatch(array $paymentIds, string $payerAccountId, string $userId): PaymentBatch
    {
        return DB::transaction(function () use ($paymentIds, $payerAccountId, $userId) {
            $account = PayerAccount::query()->findOrFail($payerAccountId);
            $payments = Payment::query()->whereIn('id', array_values(array_unique($paymentIds)))->lockForUpdate()->get();

            if ($payments->isEmpty()) {
                throw ValidationException::withMessages(['payments' => 'Aucun paiement à regrouper.']);
            }
            if ($payments->pluck('exercise_id')->unique()->count() > 1) {
                throw ValidationException::withMessages(['payments' => 'Un lot ne peut regrouper que des paiements du même exercice.']);
            }
            if ($payments->pluck('currency_id')->unique()->count() > 1 || ($account->currency_id && $payments->first()->currency_id !== $account->currency_id)) {
                throw ValidationException::withMessages(['payments' => 'Devise incohérente entre les paiements et le compte payeur.']);
            }
            foreach ($payments as $p) {
                if ($p->status !== 'validated') {
                    throw ValidationException::withMessages(['payments' => "Le paiement {$p->reference} n'est pas validé : regroupement impossible."]);
                }
                if (PaymentBatchItem::query()->where('payment_id', $p->id)->whereHas('batch', fn ($q) => $q->whereNotIn('status', ['rejected', 'closed']))->exists()) {
                    throw ValidationException::withMessages(['payments' => "Le paiement {$p->reference} figure déjà dans un lot."]);
                }
            }

            $fiscalYear = (int) $payments->first()->loadMissing('exercise')->exercise->fiscal_year;
            $batch = PaymentBatch::query()->create([
                'exercise_id' => $payments->first()->exercise_id,
                'reference' => $this->nextReference(PaymentBatch::class, 'LOT', $fiscalYear),
                'batch_date' => now()->toDateString(),
                'payer_account_id' => $account->id,
                'currency_id' => $account->currency_id ?? $payments->first()->currency_id,
                'total_amount' => (float) $payments->sum('amount'),
                'items_count' => $payments->count(),
                'status' => 'draft',
                'created_by' => $userId,
            ]);

            foreach ($payments as $p) {
                PaymentBatchItem::query()->create([
                    'payment_batch_id' => $batch->id,
                    'payment_id' => $p->id,
                    'amount' => (float) $p->amount,
                    'status' => 'pending',
                ]);
                // Rattache le paiement au lot et au compte payeur (pour le débit de trésorerie à l'exécution).
                $p->update(['batch_id' => $batch->id, 'payer_account_id' => $account->id]);
            }

            return $batch->fresh('items');
        });
    }

    /**
     * Signature/co-signature bancaire du lot (contrôle d'habilitation : compte, plafond, période). SoD :
     * un co-signataire ne peut pas être un signataire déjà apposé. Le lot n'est « signé » (et ses
     * paiements aussi) qu'une fois atteint le nombre de signatures requis (2 si co-signature obligatoire).
     */
    public function sign(PaymentBatch $batch, string $userId): PaymentBatch
    {
        if (! in_array($batch->status, ['draft', 'in_signature'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un lot en préparation/signature peut être signé.']);
        }

        return DB::transaction(function () use ($batch, $userId) {
            $account = PayerAccount::query()->findOrFail($batch->payer_account_id);
            $signatory = $this->signatures->resolveSignatory($userId, $account, (float) $batch->total_amount);

            if ($batch->signatures()->where('user_id', $userId)->exists()) {
                throw ValidationException::withMessages(['signature' => 'Ce signataire a déjà signé ce lot.']);
            }
            // Co-signature obligatoire dès qu'une habilitation impliquée l'exige.
            $requiresCosign = $batch->requires_cosign || $signatory->requires_cosign;
            $sequence = $batch->signatures()->count() + 1;

            PaymentBatchSignature::query()->create([
                'payment_batch_id' => $batch->id,
                'bank_signatory_id' => $signatory->id,
                'user_id' => $userId,
                'sequence' => $sequence,
                'signed_at' => now(),
                'signature_hash' => hash('sha256', implode('|', [$batch->id, $userId, $sequence, (string) $batch->total_amount])),
            ]);

            $signatureCount = $batch->signatures()->count();
            $complete = ! $requiresCosign || $signatureCount >= 2;

            if ($complete) {
                $batch->update(['status' => 'signed', 'requires_cosign' => $requiresCosign, 'signed_by' => $userId, 'signed_at' => now()]);
                foreach ($batch->items as $item) {
                    $item->payment?->update(['status' => 'signed']);
                }
            } else {
                $batch->update(['status' => 'in_signature', 'requires_cosign' => true]);
            }

            return $batch->fresh(['items', 'signatures']);
        });
    }

    /**
     * TRANSMISSION du lot signé à la banque (via le connecteur, Mock/HTTP), de façon IDEMPOTENTE : une
     * transmission active (envoyée/acceptée/exécutée) interdit une seconde transmission. Selon la réponse
     * de la banque, le lot est « transmis » (accepté) ou « rejeté ».
     */
    public function transmit(PaymentBatch $batch, string $userId, string $channel = 'api'): PaymentBatch
    {
        if ($batch->status !== 'signed') {
            throw ValidationException::withMessages(['status' => 'Seul un lot signé peut être transmis à la banque.']);
        }
        if ($batch->transmissions()->whereIn('status', ['sent', 'accepted', 'executed'])->exists()) {
            throw ValidationException::withMessages(['status' => 'Ce lot a déjà été transmis à la banque (transmission active).']);
        }

        return DB::transaction(function () use ($batch, $userId, $channel) {
            $batch->loadMissing('items.payment', 'exercise', 'currency');
            $attempt = $batch->transmissions()->withTrashed()->count() + 1;
            $idempotencyKey = 'batch-'.$batch->id.'-'.$attempt;

            $connector = $this->connectors->make();
            $result = $connector->submitOrder([
                'reference' => $batch->reference,
                'total' => (float) $batch->total_amount,
                'currency' => $batch->currency?->code,
                'count' => (int) $batch->items_count,
                'idempotency_key' => $idempotencyKey,
            ]);

            $accepted = ($result['status'] ?? null) === 'accepted';
            $transmission = BankTransmission::query()->create([
                'payment_batch_id' => $batch->id,
                'reference' => $this->nextReference(BankTransmission::class, 'TRB', (int) $batch->exercise->fiscal_year),
                'idempotency_key' => $idempotencyKey,
                'channel' => $channel,
                'provider' => $connector->provider(),
                'provider_reference' => $result['provider_reference'] ?? null,
                'status' => $accepted ? 'accepted' : 'rejected',
                'transmitted_by' => $userId,
                'transmitted_at' => now(),
                'response_payload' => $result,
                'reason' => $result['reason'] ?? null,
            ]);

            if ($accepted) {
                $batch->update(['status' => 'transmitted', 'transmitted_by' => $userId, 'transmitted_at' => now()]);
                foreach ($batch->items as $item) {
                    $item->payment?->update(['status' => 'transmitted']);
                }
            } else {
                $batch->update(['status' => 'rejected']);
                foreach ($batch->items as $item) {
                    $item->update(['status' => 'rejected']);
                    $item->payment?->update(['status' => 'rejected_by_bank']);
                }
            }
            $this->workflow->transition($transmission, 'WF-PAYMENT', null, $transmission->status, 'transmit', null, 'payments.create');

            return $batch->fresh(['items', 'transmissions']);
        });
    }

    /**
     * CONFIRMATION D'EXÉCUTION du lot à la réponse de la banque : chaque paiement transmis est confirmé
     * exécuté (écritures budgétaires + débit de trésorerie), via PaymentService (SoD : le confirmateur
     * ≠ préparateur et ≠ émetteur de l'ordonnancement). Le lot passe « exécuté ».
     */
    public function confirmExecution(PaymentBatch $batch, string $userId, array $data = []): PaymentBatch
    {
        if ($batch->status !== 'transmitted') {
            throw ValidationException::withMessages(['status' => 'Seul un lot transmis peut être confirmé exécuté.']);
        }

        return DB::transaction(function () use ($batch, $userId, $data) {
            $batch->loadMissing('items.payment');
            foreach ($batch->items as $item) {
                $payment = $item->payment;
                if ($payment && $payment->status === 'transmitted') {
                    $this->payments->confirmExecution($payment, $data, $userId);
                    $item->update(['status' => 'executed']);
                }
            }
            $batch->transmissions()->where('status', 'accepted')->update(['status' => 'executed']);
            $batch->update(['status' => 'executed']);

            return $batch->fresh('items');
        });
    }
}
