<?php

namespace App\Services\Expenditure;

use App\Models\Liquidation;
use App\Models\PaymentMandate;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderWithholding;
use App\Models\User;
use App\Notifications\PaymentOrderDecisionNotification;
use App\Services\Expenditure\Concerns\GeneratesDocumentReference;
use App\Services\Security\RoleConflictService;
use App\Services\Workflow\SodService;
use App\Services\Workflow\WorkflowCoordinator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class PaymentOrderService
{
    use GeneratesDocumentReference;

    public function __construct(
        private readonly WorkflowCoordinator $workflow,
        private readonly SodService $sod,
        private readonly TaxWithholdingService $rates,
        private readonly OrdonnateurDelegationService $delegations,
        private readonly RoleConflictService $roleConflicts,
    ) {}

    public function generateReference(int $fiscalYear): string
    {
        return $this->nextReference(PaymentOrder::class, 'ORD', $fiscalYear);
    }

    /**
     * Solde restant à ordonnancer d'une liquidation = net à payer − Σ ordonnancements actifs
     * (hors annulés/rejetés/rectifiés/réémis). Base des ordonnancements partiels et du non-dépassement.
     */
    /** Statuts d'ordonnancements exclus du cumul (terminaux négatifs ou remplacés). */
    private const NON_ORDERING = ['cancelled', 'rejected', 'visa_refused', 'rejected_by_accountant', 'rectified', 'reissued'];

    public function remainingToOrder(Liquidation $liquidation): float
    {
        $ordered = (float) $liquidation->paymentOrders()
            ->whereNotIn('status', self::NON_ORDERING)
            ->sum('ordered_amount');

        return round((float) $liquidation->net_amount - $ordered, 4);
    }

    /**
     * Crée un ordonnancement à partir d'une liquidation validée. Supporte les ORDONNANCEMENTS PARTIELS
     * (Lot 1) : une même liquidation peut donner lieu à plusieurs ordonnancements tant que le cumul
     * ordonnancé ne dépasse pas le montant net liquidé.
     *
     * @param  float|null  $amount  montant à ordonnancer (null = solde restant)
     */
    public function createFromLiquidation(Liquidation $liquidation, string $userId, ?float $amount = null): PaymentOrder
    {
        // Une liquidation validée, comptabilisée ou transmise peut donner lieu à l'ordonnancement
        // (la comptabilisation/transmission sont des étapes post-visa facultatives).
        if (! in_array($liquidation->status, ['validated', 'accounted', 'transmitted', 'partially_ordered'], true)) {
            throw ValidationException::withMessages(['liquidation' => 'La liquidation doit être validée.']);
        }

        return DB::transaction(function () use ($liquidation, $userId, $amount) {
            // Verrou pessimiste : sérialise les ordonnancements concurrents d'une même liquidation,
            // afin que le contrôle du solde à ordonnancer reste fiable sous concurrence.
            $liquidation = Liquidation::query()->whereKey($liquidation->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($liquidation->status, ['validated', 'accounted', 'transmitted', 'partially_ordered'], true)) {
                throw ValidationException::withMessages(['liquidation' => 'La liquidation doit être validée.']);
            }

            // Cumul ordonnancé ≤ montant net liquidé (invariant « ordonnancé ≤ liquidé »).
            $remaining = $this->remainingToOrder($liquidation);
            if ($remaining <= 0.0001) {
                throw ValidationException::withMessages(['liquidation' => 'Cette liquidation est déjà entièrement ordonnancée.']);
            }
            $orderAmount = $amount !== null ? round((float) $amount, 4) : $remaining;
            if ($orderAmount <= 0 || $orderAmount > $remaining + 0.0001) {
                throw ValidationException::withMessages([
                    'amount' => 'Montant à ordonnancer invalide (reste : '.number_format($remaining, 0, ',', ' ').').',
                ]);
            }

            $priorActive = $liquidation->paymentOrders()->whereNotIn('status', self::NON_ORDERING)->exists();
            $type = ! $priorActive && abs($orderAmount - (float) $liquidation->net_amount) < 0.01 ? 'unique' : 'partial';

            $liquidation->load('exercise', 'commitment.thirdParty');
            $commitment = $liquidation->commitment;
            $gross = (float) $liquidation->gross_amount;
            $net = (float) $liquidation->net_amount;

            $order = PaymentOrder::query()->create([
                'exercise_id' => $liquidation->exercise_id,
                'liquidation_id' => $liquidation->id,
                // Reprise sans ressaisie des rattachements de la chaîne (anti-IDOR + traçabilité).
                'need_id' => $liquidation->need_id ?? $commitment?->need_id,
                'commitment_id' => $liquidation->commitment_id,
                'third_party_id' => $commitment?->third_party_id,
                'reference' => $this->generateReference($liquidation->exercise->fiscal_year),
                'order_type' => $type,
                'order_date' => now()->toDateString(),
                'ordered_amount' => $orderAmount,
                'gross_amount' => $gross,
                'withholdings_amount' => round(max(0, $gross - $net), 4),
                'net_amount' => $orderAmount,
                'beneficiary_name' => $commitment?->thirdParty?->legal_name,
                'currency_id' => $liquidation->currency_id,
                'status' => 'draft',
                'created_by' => $userId,
                'manager_id' => $userId,
            ]);

            // Retenues/reversements repris de la liquidation, en lignes distinctes (Lot 3).
            $this->generateWithholdings($order, $liquidation);

            $this->workflow->transition($order, 'WF-PAYMENT-ORDER', null, 'draft', 'created', 'draft', 'payment_orders.create', 'payment_orders.validate');

            return $order;
        });
    }

    /**
     * Génère les lignes de retenues/reversements de l'ordonnancement à partir des retenues de la
     * liquidation (TVA + garantie/fiscale/sociale), au prorata de la tranche ordonnancée. Chaque ligne
     * porte le compte d'imputation et l'organisme bénéficiaire issus du référentiel de taux.
     */
    public function generateWithholdings(PaymentOrder $order, Liquidation $liquidation): void
    {
        $net = (float) $liquidation->net_amount;
        $fraction = $net > 0 ? (float) $order->ordered_amount / $net : 1.0;

        $sources = [
            'TVA' => (float) $liquidation->taxes_amount,
            'RG' => (float) $liquidation->retention_guarantee,
            'RF' => (float) $liquidation->retention_fiscal,
            'RS' => (float) $liquidation->retention_social,
        ];

        foreach ($sources as $code => $amount) {
            if ($amount <= 0.0001) {
                continue;
            }
            $rate = $this->rates->rateModel($code, $liquidation->invoice_date);
            PaymentOrderWithholding::query()->create([
                'payment_order_id' => $order->id,
                'code' => $code,
                'label' => $rate?->label ?? $code,
                'base' => (float) $liquidation->gross_amount,
                'rate' => (float) ($rate?->rate ?? 0),
                'amount' => round($amount * $fraction, 4),
                'reversal_beneficiary' => $rate?->label,
                'account_code' => $rate?->account_code,
                'reversal_status' => 'pending',
            ]);
        }
    }

    /**
     * Contrôle bloquant du bénéficiaire (Lot 3) : le tiers doit être actif et disposer d'un compte
     * bancaire validé au référentiel des tiers. Appelé avant l'approbation.
     */
    public function assertBeneficiaryEligible(PaymentOrder $order): void
    {
        $order->loadMissing('thirdParty.bankAccounts');
        $tp = $order->thirdParty;
        if (! $tp || ! $tp->isEligible()) {
            throw ValidationException::withMessages(['beneficiary' => 'Le bénéficiaire est inactif/bloqué ou non validé : ordonnancement impossible.']);
        }
        if ($tp->bankAccounts->isEmpty()) {
            throw ValidationException::withMessages(['beneficiary' => 'Le bénéficiaire n\'a pas de compte bancaire au référentiel des tiers.']);
        }
    }

    /**
     * Anomalies (non bloquantes) du bénéficiaire pour affichage écran (checklist de contrôle).
     *
     * @return array<int, string>
     */
    public function beneficiaryIssues(PaymentOrder $order): array
    {
        $order->loadMissing('thirdParty.bankAccounts');
        $tp = $order->thirdParty;
        $issues = [];
        if (! $tp || ! $tp->isEligible()) {
            $issues[] = 'Bénéficiaire inactif, bloqué ou non validé.';
        }
        if ($tp && $tp->bankAccounts->isEmpty()) {
            $issues[] = 'Aucun compte bancaire au référentiel des tiers.';
        }

        return $issues;
    }

    /**
     * Soumission du dossier préparé au circuit de contrôle. Notifie les valideurs. Rétro-compatible :
     * ne change rien au chemin historique createFromLiquidation → emit (l'émission accepte draft).
     */
    public function submit(PaymentOrder $order, string $userId): PaymentOrder
    {
        if (! in_array($order->status, ['draft', 'in_preparation', 'returned', 'resubmitted', 'awaiting_completion'], true)) {
            throw ValidationException::withMessages(['status' => 'Le dossier doit être préparé avant soumission.']);
        }

        return DB::transaction(function () use ($order) {
            $old = $order->status;
            $order->update(['status' => 'submitted', 'submitted_at' => $order->submitted_at ?? now()]);
            $this->workflow->transition($order, 'WF-PAYMENT-ORDER', $old, 'submitted', 'submit', null, 'payment_orders.create', 'payment_orders.validate');

            return $order->fresh(['liquidation.commitment.thirdParty']);
        });
    }

    /** Éligibilité à l'approbation par l'ordonnateur : dossier préparé, soumis ou en cours de contrôle. */
    private function isApprovable(PaymentOrder $order): bool
    {
        return in_array($order->status, [
            'draft', 'in_control', 'submitted', 'resubmitted', 'financial_control', 'visa_granted', 'in_approval',
        ], true);
    }

    /**
     * APPROBATION par l'ordonnateur (Lot 2) : l'autorité compétente approuve l'ordonnancement. SoD :
     * l'ordonnateur ne peut pas être le créateur du dossier. L'émission/signature suit (Lots 5-6).
     */
    public function approve(PaymentOrder $order, string $userId): PaymentOrder
    {
        if (! $this->isApprovable($order)) {
            throw ValidationException::withMessages(['status' => 'Ordonnancement non éligible à l\'approbation.']);
        }
        // Contrôle bloquant du bénéficiaire (actif + compte bancaire) avant l'approbation.
        $this->assertBeneficiaryEligible($order);
        $this->sod->assertDistinctActor($order->created_by, $userId, 'l\'approbation');

        $result = DB::transaction(function () use ($order, $userId) {
            $old = $order->status;
            $order->update(['status' => 'approved', 'ordonnateur_id' => $userId, 'approved_at' => now()]);
            $this->workflow->transition($order, 'WF-PAYMENT-ORDER', $old, 'approved', 'approve', null, 'payment_orders.validate');

            return $order->fresh(['liquidation.commitment.thirdParty']);
        });

        $this->notifyManager($result, 'approved');

        return $result;
    }

    /**
     * SIGNATURE DU MANDAT (Lot 5) : l'ordonnateur (ou son suppléant) signe un ordonnancement approuvé.
     * La signature n'est autorisée que si une DÉLÉGATION active la couvre (signataire, plafond, période,
     * périmètre) — contrôle bloquant sur le référentiel de délégations. Produit un MANDAT dédié
     * (n°, bénéficiaire, montant, empreinte), rend le mandat immuable et fait passer l'ordonnancement
     * à « signed » (prêt à l'émission). SoD : le signataire ne peut pas être le créateur du dossier.
     */
    public function sign(PaymentOrder $order, string $userId): PaymentOrder
    {
        if (! in_array($order->status, ['approved', 'visa_granted', 'in_approval'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un ordonnancement approuvé peut être signé.']);
        }
        // Le bénéficiaire doit rester éligible à la signature (actif + compte bancaire).
        $this->assertBeneficiaryEligible($order);
        $this->sod->assertDistinctActor($order->created_by, $userId, 'la signature du mandat');

        // Lot 7 : le signataire ne doit pas cumuler de rôles incompatibles avec l'acte de signature (§29).
        if ($signatory = User::query()->find($userId)) {
            $this->roleConflicts->assertSignatureAllowed($signatory);
        }

        // Contrôle bloquant du référentiel de délégations : couverture signataire/plafond/période/périmètre.
        $delegation = $this->delegations->resolveForSignature($userId, $order);

        return DB::transaction(function () use ($order, $userId, $delegation) {
            $order->loadMissing('exercise', 'currency', 'thirdParty.bankAccounts');
            $account = $order->thirdParty?->bankAccounts?->first();
            $signedAt = now();
            $reference = $this->nextReference(PaymentMandate::class, 'MND', (int) $order->exercise->fiscal_year);

            // Empreinte d'immuabilité posée à la création (signature_hash est un champ protégé une fois signé).
            $hash = hash('sha256', implode('|', [$order->id, $reference, $userId, (string) $order->net_amount, $signedAt->toIso8601String()]));

            $mandate = PaymentMandate::query()->create([
                'payment_order_id' => $order->id,
                'delegation_id' => $delegation->id,
                'reference' => $reference,
                'mandate_date' => $signedAt->toDateString(),
                'amount' => (float) $order->net_amount,
                'currency_id' => $order->currency_id,
                'beneficiary_name' => $order->beneficiary_name ?? $order->thirdParty?->legal_name,
                'beneficiary_account' => $order->beneficiary_account ?? $account?->iban_or_account,
                'signatory_id' => $userId,
                'signed_at' => $signedAt,
                'signature_hash' => $hash,
                'status' => 'signed',
                'version' => (int) $order->version,
                'created_by' => $userId,
            ]);

            $old = $order->status;
            $order->update([
                'status' => 'signed',
                'signed_by' => $userId,
                'signed_at' => $signedAt,
                'mandate_number' => $mandate->reference,
                'mandate_date' => $mandate->mandate_date,
            ]);
            $this->workflow->transition($order, 'WF-PAYMENT-ORDER', $old, 'signed', 'sign', null, 'payment_orders.validate');

            return $order->fresh(['liquidation.commitment.thirdParty', 'mandate']);
        });
    }

    /**
     * ÉMISSION de l'ordre de paiement : rend l'ordonnancement disponible au paiement (statut « issued »
     * attendu par le module Paiement). Accepte draft/in_control (legacy) ou approved (circuit enrichi).
     * SoD : l'émetteur ne peut pas être le créateur.
     */
    public function emit(PaymentOrder $order, string $userId): PaymentOrder
    {
        return DB::transaction(function () use ($order, $userId) {
            // Verrou + recontrôle du statut : empêche une double émission concurrente.
            $order = PaymentOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($order->status, ['draft', 'in_control', 'approved', 'signed', 'ready_to_transmit'], true)) {
                throw ValidationException::withMessages(['status' => 'Ordonnancement non éligible à l\'émission.']);
            }

            // Séparation des fonctions : l'émetteur ne peut pas être le créateur de l'ordonnancement.
            $this->sod->assertDistinctActor($order->created_by, $userId, 'l\'émission');

            $old = $order->status;
            $order->update([
                'status' => 'issued',
                'issued_by' => $userId,
                'transmitted_at' => $order->transmitted_at ?? now(),
            ]);
            $this->workflow->transition($order, 'WF-PAYMENT-ORDER', $old, 'issued', 'emit', 'emit', 'payment_orders.validate', 'payments.create');

            $this->updateLiquidationOrderingStatus($order);

            return $order->fresh(['liquidation.commitment.thirdParty']);
        });
    }

    /**
     * Met à jour l'exécution de la liquidation : « totalement ordonnancée » lorsque le solde à
     * ordonnancer est épuisé (bloque toute nouvelle création), sinon « partiellement ordonnancée »
     * (laisse la liquidation ordonnançable pour le solde). N'affecte pas une liquidation en aval.
     */
    private function updateLiquidationOrderingStatus(PaymentOrder $order): void
    {
        $liq = $order->liquidation;
        if (! $liq || ! in_array($liq->status, ['validated', 'accounted', 'transmitted', 'partially_ordered'], true)) {
            return;
        }
        $liq->update(['status' => $this->remainingToOrder($liq) <= 0.0001 ? 'fully_ordered' : 'partially_ordered']);
    }

    /**
     * ORDONNANCEMENT DÉFINITIF (Lot 4) : sur un ordonnancement approuvé/émis, le marque « définitif »
     * et clôt le cycle d'ordonnancement de la liquidation (plus aucun ordonnancement possible).
     */
    public function markDefinitive(PaymentOrder $order, string $userId): PaymentOrder
    {
        if (! in_array($order->status, ['approved', 'issued'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un ordonnancement approuvé/émis peut être marqué définitif.']);
        }

        return DB::transaction(function () use ($order) {
            $order->update(['order_type' => 'definitive']);
            $liq = $order->liquidation;
            if ($liq && in_array($liq->status, ['validated', 'accounted', 'transmitted', 'partially_ordered'], true)) {
                $liq->update(['status' => 'fully_ordered']);
            }

            return $order->fresh(['liquidation']);
        });
    }

    /**
     * RECTIFICATION (Lot 4) : un ordonnancement approuvé/émis est immuable ; toute correction crée une
     * NOUVELLE version rattachée à l'original (parent + version+1, type « rectificative »). L'original
     * passe « rectifié » (verrouillé, exclu du cumul → pas de double paiement) ; la nouvelle repart au
     * circuit.
     */
    public function rectify(PaymentOrder $original, array $data, string $userId): PaymentOrder
    {
        if (! in_array($original->status, ['approved', 'issued'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un ordonnancement approuvé/émis peut être rectifié.']);
        }
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de rectification est obligatoire.']);
        }

        return $this->supersede($original, 'rectified', 'rectificative', (float) ($data['ordered_amount'] ?? $original->ordered_amount), $userId);
    }

    /**
     * RÉÉMISSION (Lot 4) : un mandat retourné/rejeté/annulé peut être réémis. L'original passe « réémis »
     * (exclu du cumul → pas de double paiement) ; une nouvelle version rattachée repart au circuit.
     */
    public function reissue(PaymentOrder $original, string $reason, string $userId): PaymentOrder
    {
        if (! in_array($original->status, ['returned', 'rejected', 'visa_refused', 'cancelled', 'returned_by_accountant'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un ordonnancement retourné/rejeté/annulé peut être réémis.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de réémission est obligatoire.']);
        }

        return $this->supersede($original, 'reissued', 'reissue', (float) $original->ordered_amount, $userId);
    }

    /**
     * Remplace un ordonnancement (rectification/réémission) : l'original passe à l'état « remplacé »
     * (exclu du cumul), une nouvelle version rattachée est créée pour le montant, avec contrôle du
     * solde ordonnançable (l'original étant désormais exclu) et reprise des retenues.
     */
    private function supersede(PaymentOrder $original, string $supersededStatus, string $newType, float $amount, string $userId): PaymentOrder
    {
        return DB::transaction(function () use ($original, $supersededStatus, $newType, $amount, $userId) {
            $liq = Liquidation::query()->whereKey($original->liquidation_id)->lockForUpdate()->firstOrFail();
            $liq->loadMissing('exercise');

            // L'original devient « remplacé » (immuable, exclu du cumul) AVANT le contrôle du solde.
            $original->update(['status' => $supersededStatus]);
            // Le mandat éventuel de l'original est neutralisé (remplacé) : plus aucun ordre de payer actif.
            $original->mandates()->where('status', 'signed')->each(fn (PaymentMandate $m) => $m->update(['status' => 'superseded']));
            if ($liq->status === 'fully_ordered') {
                $liq->update(['status' => 'validated']); // rouvre la liquidation pour la nouvelle version
            }

            $amount = round($amount, 4);
            if ($amount <= 0 || $amount > $this->remainingToOrder($liq) + 0.0001) {
                throw ValidationException::withMessages(['ordered_amount' => 'Le montant dépasse le solde ordonnançable de la liquidation.']);
            }

            $new = PaymentOrder::query()->create([
                'exercise_id' => $original->exercise_id,
                'liquidation_id' => $original->liquidation_id,
                'need_id' => $original->need_id,
                'commitment_id' => $original->commitment_id,
                'third_party_id' => $original->third_party_id,
                'parent_payment_order_id' => $original->id,
                'version' => (int) $original->version + 1,
                'order_type' => $newType,
                'reference' => $this->generateReference($liq->exercise->fiscal_year),
                'order_date' => now()->toDateString(),
                'ordered_amount' => $amount,
                'gross_amount' => (float) $liq->gross_amount,
                'withholdings_amount' => round(max(0, (float) $liq->gross_amount - (float) $liq->net_amount), 4),
                'net_amount' => $amount,
                'beneficiary_name' => $original->beneficiary_name,
                'currency_id' => $original->currency_id,
                'status' => 'draft',
                'created_by' => $userId,
                'manager_id' => $userId,
            ]);

            $this->generateWithholdings($new, $liq);
            $this->workflow->transition($new, 'WF-PAYMENT-ORDER', null, 'draft', 'created', 'draft', 'payment_orders.create', 'payment_orders.validate');

            return $new->fresh();
        });
    }

    /**
     * Retour pour correction (motivé) : le dossier repart au gestionnaire. Acteur ≠ créateur (SoD).
     */
    public function returnForCorrection(PaymentOrder $order, string $userId, string $reason): PaymentOrder
    {
        if (! in_array($order->status, ['submitted', 'resubmitted', 'in_control', 'financial_control', 'in_approval', 'awaiting_visa'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un ordonnancement en cours de contrôle peut être retourné.']);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de retour est obligatoire.']);
        }
        $this->sod->assertDistinctActor($order->created_by, $userId, 'le retour pour correction');

        $result = DB::transaction(function () use ($order, $reason) {
            $old = $order->status;
            $order->update(['status' => 'returned']);
            $this->workflow->transition($order, 'WF-PAYMENT-ORDER', $old, 'returned', 'return', null, 'payment_orders.validate', 'payment_orders.create', $reason);

            return $order->fresh();
        });

        $this->notifyManager($result, 'returned', $reason);

        return $result;
    }

    /** Rejet définitif (motivé). Acteur ≠ créateur (SoD). */
    public function reject(PaymentOrder $order, string $reason, ?string $userId = null): PaymentOrder
    {
        return $this->terminate($order, 'rejected', 'le rejet', $reason, $userId ?? (string) auth()->id());
    }

    /** Refus de visa (motivé) par le contrôleur financier. Acteur ≠ créateur (SoD). */
    public function refuseVisa(PaymentOrder $order, string $userId, string $reason): PaymentOrder
    {
        if (! $this->isApprovable($order)) {
            throw ValidationException::withMessages(['status' => 'Refus de visa impossible : dossier non éligible.']);
        }

        return $this->terminate($order, 'visa_refused', 'le refus de visa', $reason, $userId);
    }

    /** Suspension temporaire (motivée). Acteur ≠ créateur (SoD). */
    public function suspend(PaymentOrder $order, string $userId, string $reason): PaymentOrder
    {
        if (in_array($order->status, ['issued', 'transmitted', 'taken_charge', 'paid', 'executed', 'rejected', 'cancelled', 'closed', 'archived'], true)) {
            throw ValidationException::withMessages(['status' => 'Cet ordonnancement ne peut pas être suspendu dans son état actuel.']);
        }

        return $this->terminate($order, 'suspended', 'la suspension', $reason, $userId);
    }

    /**
     * Transition terminale/bloquante motivée (rejet / refus de visa / suspension) : consigne le motif
     * et notifie le gestionnaire. Acteur ≠ créateur (SoD).
     */
    private function terminate(PaymentOrder $order, string $target, string $label, string $reason, string $userId): PaymentOrder
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif est obligatoire.']);
        }
        $this->sod->assertDistinctActor($order->created_by, $userId, $label);

        $result = DB::transaction(function () use ($order, $target, $reason) {
            $order = PaymentOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $old = $order->status;
            $order->update(['status' => $target]);
            $this->workflow->transition($order, 'WF-PAYMENT-ORDER', $old, $target, $target, null, 'payment_orders.validate', null, $reason);

            return $order->fresh();
        });

        $this->notifyManager($result, $target, $reason);

        return $result;
    }

    /** Notifie le gestionnaire (ou le créateur) de la décision prise sur l'ordonnancement. */
    private function notifyManager(PaymentOrder $order, string $decision, ?string $reason = null): void
    {
        $manager = $order->manager()->first()
            ?? User::query()->find($order->created_by);
        if ($manager) {
            Notification::send($manager, new PaymentOrderDecisionNotification($order->reference, $decision, $reason));
        }
    }
}
