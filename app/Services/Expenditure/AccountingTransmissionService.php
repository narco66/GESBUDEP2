<?php

namespace App\Services\Expenditure;

use App\Models\AccountingAcceptance;
use App\Models\MandateBatch;
use App\Models\MandateBatchItem;
use App\Models\MandateTransmission;
use App\Models\PaymentOrder;
use App\Services\Expenditure\Concerns\GeneratesDocumentReference;
use App\Services\Workflow\SodService;
use App\Services\Workflow\WorkflowCoordinator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Chaîne comptable de l'ordonnancement (Lot 6) : bordereau de mandats, transmission à l'Agent
 * comptable et prise en charge comptable. Applique la SÉPARATION DES FONCTIONS structurante
 * ordonnateur ≠ Agent comptable : l'ordonnateur prépare et transmet le bordereau ; le comptable,
 * acteur distinct, en accuse réception puis prend en charge (ou rejette/retourne) chaque mandat.
 */
class AccountingTransmissionService
{
    use GeneratesDocumentReference;

    public function __construct(
        private readonly WorkflowCoordinator $workflow,
        private readonly SodService $sod,
    ) {}

    /**
     * Constitue un bordereau (brouillon) regroupant des ordonnancements ÉMIS du même exercice. Chaque
     * ordonnancement ne peut appartenir qu'à un seul bordereau ouvert (unicité de ligne).
     *
     * @param  array<int, string>  $orderIds
     */
    public function createBatch(array $orderIds, string $userId): MandateBatch
    {
        return DB::transaction(function () use ($orderIds, $userId) {
            $orders = PaymentOrder::query()
                ->whereIn('id', array_values(array_unique($orderIds)))
                ->lockForUpdate()
                ->get();

            if ($orders->isEmpty()) {
                throw ValidationException::withMessages(['orders' => 'Aucun ordonnancement à transmettre.']);
            }
            if ($orders->pluck('exercise_id')->unique()->count() > 1) {
                throw ValidationException::withMessages(['orders' => 'Un bordereau ne peut regrouper que des ordonnancements du même exercice.']);
            }
            foreach ($orders as $order) {
                if ($order->status !== 'issued') {
                    throw ValidationException::withMessages(['orders' => "L'ordonnancement {$order->reference} n'est pas émis : transmission impossible."]);
                }
                $inOpenBatch = MandateBatchItem::query()
                    ->where('payment_order_id', $order->id)
                    ->whereHas('batch', fn ($q) => $q->whereNotIn('status', ['returned', 'closed']))
                    ->exists();
                if ($inOpenBatch) {
                    throw ValidationException::withMessages(['orders' => "L'ordonnancement {$order->reference} figure déjà dans un bordereau."]);
                }
            }

            $exerciseId = $orders->first()->exercise_id;
            $fiscalYear = (int) $orders->first()->loadMissing('exercise')->exercise->fiscal_year;

            $batch = MandateBatch::query()->create([
                'exercise_id' => $exerciseId,
                'reference' => $this->nextReference(MandateBatch::class, 'BOR', $fiscalYear),
                'batch_date' => now()->toDateString(),
                'total_amount' => (float) $orders->sum('ordered_amount'),
                'items_count' => $orders->count(),
                'status' => 'draft',
                'created_by' => $userId,
            ]);

            foreach ($orders as $order) {
                MandateBatchItem::query()->create([
                    'mandate_batch_id' => $batch->id,
                    'payment_order_id' => $order->id,
                    'payment_mandate_id' => $order->mandates()->where('status', 'signed')->value('id'),
                    'amount' => (float) $order->ordered_amount,
                    'status' => 'pending',
                    'created_by' => $userId,
                ]);
            }

            return $batch->fresh('items');
        });
    }

    /**
     * Transmet le bordereau à l'Agent comptable : crée l'acte de transmission (canal, émetteur, date)
     * et fait passer les ordonnancements « émis → transmis ». Réalisé par l'ordonnateur.
     */
    public function transmit(MandateBatch $batch, string $userId, string $channel = 'internal'): MandateBatch
    {
        if ($batch->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Seul un bordereau en préparation peut être transmis.']);
        }

        return DB::transaction(function () use ($batch, $userId, $channel) {
            $batch->loadMissing('items.paymentOrder', 'exercise');
            $now = now();

            MandateTransmission::query()->create([
                'mandate_batch_id' => $batch->id,
                'reference' => $this->nextReference(MandateTransmission::class, 'TRN', (int) $batch->exercise->fiscal_year),
                'channel' => $channel,
                'transmitted_by' => $userId,
                'transmitted_at' => $now,
                'status' => 'sent',
            ]);

            foreach ($batch->items as $item) {
                $order = $item->paymentOrder;
                if ($order && $order->status === 'issued') {
                    $old = $order->status;
                    $order->update(['status' => 'transmitted', 'transmitted_at' => $order->transmitted_at ?? $now]);
                    $this->workflow->transition($order, 'WF-PAYMENT-ORDER', $old, 'transmitted', 'transmit', null, 'payment_orders.validate');
                }
            }

            $batch->update(['status' => 'transmitted', 'transmitted_by' => $userId, 'transmitted_at' => $now]);

            return $batch->fresh('items', 'transmission');
        });
    }

    /**
     * Accusé de réception du bordereau par l'Agent comptable : distinct de l'ordonnateur (SoD).
     * Fait passer les ordonnancements « transmis → reçu ».
     */
    public function acknowledge(MandateBatch $batch, string $userId): MandateBatch
    {
        if ($batch->status !== 'transmitted') {
            throw ValidationException::withMessages(['status' => 'Seul un bordereau transmis peut être réceptionné.']);
        }
        // Séparation des fonctions : le comptable qui réceptionne ≠ l'ordonnateur qui a transmis.
        $this->sod->assertDistinctActor($batch->transmitted_by, $userId, 'la réception du bordereau');

        return DB::transaction(function () use ($batch, $userId) {
            $batch->loadMissing('items.paymentOrder');
            $now = now();

            $batch->transmissions()->where('status', 'sent')->update([
                'received_by' => $userId,
                'received_at' => $now,
                'status' => 'acknowledged',
            ]);

            foreach ($batch->items as $item) {
                $order = $item->paymentOrder;
                if ($order && $order->status === 'transmitted') {
                    $old = $order->status;
                    $order->update(['status' => 'received']);
                    $this->workflow->transition($order, 'WF-PAYMENT-ORDER', $old, 'received', 'acknowledge', null, 'payment_orders.take_charge');
                }
            }

            $batch->update(['status' => 'acknowledged', 'acknowledged_by' => $userId, 'acknowledged_at' => $now]);

            return $batch->fresh('items', 'transmission');
        });
    }

    /**
     * PRISE EN CHARGE COMPTABLE d'un ordonnancement par l'Agent comptable (décision distincte de
     * l'ordonnateur). Rend l'ordonnancement payable (« pris en charge »). SoD : le comptable ≠
     * l'ordonnateur (créateur/approbateur/transmetteur) du dossier.
     */
    public function takeCharge(PaymentOrder $order, string $userId, array $data = []): AccountingAcceptance
    {
        return $this->decide($order, $userId, 'taken_charge', $data['account_code'] ?? null, null);
    }

    /** Retour motivé au circuit (anomalie corrigeable) : l'ordonnancement repart pour correction. */
    public function returnByAccountant(PaymentOrder $order, string $userId, string $reason): AccountingAcceptance
    {
        return $this->decide($order, $userId, 'returned', null, $reason);
    }

    /** Rejet définitif motivé par l'Agent comptable. */
    public function rejectByAccountant(PaymentOrder $order, string $userId, string $reason): AccountingAcceptance
    {
        return $this->decide($order, $userId, 'rejected', null, $reason);
    }

    /** Décision comptable commune (prise en charge / retour / rejet), avec contrôles SoD et statut. */
    private function decide(PaymentOrder $order, string $userId, string $decision, ?string $accountCode, ?string $reason): AccountingAcceptance
    {
        if (! in_array($order->status, ['received', 'transmitted', 'accounting_control'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un ordonnancement transmis/reçu peut faire l\'objet d\'une décision comptable.']);
        }
        if (in_array($decision, ['returned', 'rejected'], true) && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif est obligatoire pour un retour ou un rejet.']);
        }
        // Séparation des fonctions ordonnateur ≠ Agent comptable (créateur, approbateur, signataire).
        $this->sod->assertDistinctActor($order->ordonnateur_id, $userId, 'la prise en charge comptable');
        $this->sod->assertDistinctActor($order->created_by, $userId, 'la prise en charge comptable');
        $this->sod->assertDistinctActor($order->signed_by, $userId, 'la prise en charge comptable');

        return DB::transaction(function () use ($order, $userId, $decision, $accountCode, $reason) {
            $order = PaymentOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $order->loadMissing('exercise');

            $newStatus = match ($decision) {
                'taken_charge' => 'taken_charge',
                'returned' => 'returned_by_accountant',
                'rejected' => 'rejected_by_accountant',
            };

            $acceptance = AccountingAcceptance::query()->create([
                'payment_order_id' => $order->id,
                'mandate_batch_id' => $order->batchItems()->latest()->value('mandate_batch_id'),
                'payment_mandate_id' => $order->mandates()->where('status', 'signed')->value('id'),
                'reference' => $this->nextReference(AccountingAcceptance::class, 'PEC', (int) $order->exercise->fiscal_year),
                'decision' => $decision,
                'amount' => (float) $order->ordered_amount,
                'account_code' => $accountCode,
                'accountant_id' => $userId,
                'decided_at' => now(),
                'reason' => $reason,
            ]);

            $old = $order->status;
            $order->update(array_merge(
                ['status' => $newStatus],
                $decision === 'taken_charge' ? ['taken_charge_by' => $userId, 'taken_charge_at' => now()] : [],
            ));
            $this->workflow->transition($order, 'WF-PAYMENT-ORDER', $old, $newStatus, 'accounting_'.$decision, null, 'payment_orders.take_charge', null, $reason);

            // Mise à jour de la ligne de bordereau et consolidation du statut du bordereau.
            $itemStatus = $decision === 'taken_charge' ? 'taken_charge' : $decision;
            $item = $order->batchItems()->latest()->first();
            if ($item) {
                $item->update(['status' => $itemStatus]);
                $this->rollupBatch($item->mandate_batch_id);
            }

            return $acceptance;
        });
    }

    /** Consolide le statut d'un bordereau à partir des décisions comptables de ses lignes. */
    private function rollupBatch(string $batchId): void
    {
        $batch = MandateBatch::query()->find($batchId);
        if (! $batch) {
            return;
        }
        $items = MandateBatchItem::query()->where('mandate_batch_id', $batchId)->get();
        $total = $items->count();
        $pending = $items->where('status', 'pending')->count();
        $taken = $items->where('status', 'taken_charge')->count();

        $status = match (true) {
            $pending === 0 && $taken === $total => 'taken_charge',
            $pending === 0 && $taken > 0 => 'partially_taken_charge',
            $pending === 0 => 'returned',
            $taken > 0 => 'partially_taken_charge',
            default => $batch->status, // encore des lignes en attente, aucune prise en charge
        };

        if ($status !== $batch->status) {
            $batch->update(['status' => $status]);
        }
    }
}
