<?php

namespace App\Services\Expenditure;

use App\Models\Commitment;
use App\Models\GoodsReceipt;
use App\Models\Liquidation;
use App\Models\User;
use App\Notifications\LiquidationDecisionNotification;
use App\Services\Expenditure\Concerns\GeneratesDocumentReference;
use App\Services\Workflow\SodService;
use App\Services\Workflow\WorkflowCoordinator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class LiquidationService
{
    use GeneratesDocumentReference;

    public function __construct(
        private readonly WorkflowCoordinator $workflow,
        private readonly SodService $sod,
        private readonly SupplierInvoiceService $invoices,
    ) {}

    public function generateReference(int $fiscalYear): string
    {
        return $this->nextReference(Liquidation::class, 'LIQ', $fiscalYear);
    }

    public function createFromCommitment(Commitment $commitment, array $data): Liquidation
    {
        return DB::transaction(function () use ($commitment, $data) {
            // Verrou pessimiste : sérialise les liquidations concurrentes d'un même engagement,
            // afin que le contrôle du solde liquidable soit fiable sous concurrence.
            $commitment = Commitment::query()->whereKey($commitment->getKey())->lockForUpdate()->firstOrFail();

            // Un engagement RÉDUIT (dégagement post-visa, Engagement Lot 5) reste liquidable sur son
            // net engagé restant : on l'accepte au même titre qu'un engagement visé/approuvé.
            if (! in_array($commitment->status, ['approved', 'vised', 'reduced'], true)) {
                throw ValidationException::withMessages(['commitment' => 'L\'engagement doit être visé avant liquidation.']);
            }

            // Une livraison rejetée (PV de rejet) ne peut pas être liquidée (Lot 3, service fait).
            if (GoodsReceipt::query()->where('commitment_id', $commitment->id)->where('pv_status', 'rejected')->exists()) {
                throw ValidationException::withMessages(['reception' => 'Une réception a été rejetée pour cet engagement : liquidation impossible.']);
            }

            // Base engagée de référence = NET engagé (total − dégagements), et non le montant brut
            // d'origine : après une réduction, le plafond liquidable suit le net réellement engagé.
            $netEngaged = $commitment->netEngagedAmount();

            $gross = (float) ($data['gross_amount'] ?? $netEngaged);
            $taxes = (float) ($data['taxes_amount'] ?? 0);
            $deductions = (float) ($data['deductions_amount'] ?? 0);
            $penalties = (float) ($data['penalties_amount'] ?? 0);
            $advances = (float) ($data['advances_amount'] ?? 0);

            // Toutes les composantes de retenue sont positives et VIENNENT EN DIMINUTION du brut :
            // net à payer = brut − (TVA retenue + autres retenues + pénalités + avances déjà versées).
            foreach (['gross_amount' => $gross, 'taxes_amount' => $taxes, 'deductions_amount' => $deductions, 'penalties_amount' => $penalties, 'advances_amount' => $advances] as $field => $value) {
                if ($value < 0) {
                    throw ValidationException::withMessages([$field => 'Les montants ne peuvent pas être négatifs.']);
                }
            }

            $net = $gross - $taxes - $deductions - $penalties - $advances;

            if ($net <= 0) {
                throw ValidationException::withMessages(['gross_amount' => 'Le montant net doit être positif.']);
            }

            if ($net > $gross + 0.001) {
                throw ValidationException::withMessages(['gross_amount' => 'Le montant net ne peut pas dépasser le montant brut.']);
            }

            // Plafond CUMULÉ : net ≤ NET ENGAGÉ − liquidations déjà émises (hors rejetées/annulées).
            // Garantit l'invariant « Σ liquidations ≤ net engagé » et bloque la double/sur-liquidation
            // (net engagé = total − dégagements, cohérent avec les réductions de l'engagement).
            $alreadyLiquidated = (float) $commitment->liquidations()
                ->whereNotIn('status', ['rejected', 'cancelled', 'rectified'])
                ->sum('net_amount');
            $remaining = $netEngaged - $alreadyLiquidated;
            $priorActive = $commitment->liquidations()->whereNotIn('status', ['rejected', 'cancelled', 'rectified'])->exists();

            // Type de liquidation : « unique » si elle couvre la totalité du reste sans antécédent,
            // sinon « partielle » (plusieurs liquidations partielles peuvent porter sur un engagement).
            $type = $data['liquidation_type']
                ?? (! $priorActive && abs($net - $netEngaged) < 0.01 ? 'unique' : 'partial');

            if ($net > $remaining + 0.001) {
                throw ValidationException::withMessages([
                    'gross_amount' => 'Le montant net dépasse le solde liquidable de l\'engagement. Reste à liquider : '
                        .number_format(max(0, $remaining), 0, ',', ' ').' FCFA',
                ]);
            }

            $commitment->loadMissing('exercise', 'contract');

            // Anti-doublon (Lot 4) : si un numéro de facture est fourni, on enregistre/réutilise la
            // facture fournisseur (unicité fournisseur+numéro+exercice ; refus si déjà liquidée/annulée).
            $invoice = null;
            if (trim((string) ($data['invoice_reference'] ?? '')) !== '') {
                $invoice = $this->invoices->register($commitment, $data);
            }

            $liquidation = Liquidation::query()->create([
                'exercise_id' => $commitment->exercise_id,
                'commitment_id' => $commitment->id,
                // Lien direct vers le besoin d'origine (reprise sans ressaisie + périmètre anti-IDOR).
                'need_id' => $commitment->need_id,
                'supplier_invoice_id' => $invoice?->id,
                'liquidation_type' => $type,
                'reference' => $data['reference'] ?? $this->generateReference($commitment->exercise->fiscal_year),
                'invoice_reference' => $data['invoice_reference'] ?? null,
                'invoice_date' => $data['invoice_date'] ?? now()->toDateString(),
                'gross_amount' => $gross,
                'taxes_amount' => $taxes,
                'deductions_amount' => $deductions,
                'penalties_amount' => $penalties,
                'advances_amount' => $advances,
                'net_amount' => $net,
                // Décomposition détaillée initiale (affinée au Lot 5).
                'invoiced_amount' => $gross,
                'eligible_amount' => $gross,
                'accepted_amount' => $gross,
                'exchange_rate' => (float) ($data['exchange_rate'] ?? 1),
                'currency_id' => $commitment->currency_id,
                'status' => 'service_done',
                'created_by' => Auth::id(),
                'manager_id' => Auth::id(),
            ]);

            // Facture consommée : usage unique (elle ne pourra plus être réutilisée pour une liquidation).
            if ($invoice) {
                $this->invoices->markLiquidated($invoice);
            }

            $this->workflow->transition($liquidation, 'WF-LIQUIDATION', null, 'service_done', 'created', 'service_done', 'liquidations.create', 'liquidations.validate');

            return $liquidation;
        });
    }

    /**
     * Solde restant à liquider d'un engagement = net engagé − Σ liquidations actives (hors
     * rejetées/annulées/rectifiées). Base des liquidations partielles et du contrôle de non-dépassement.
     */
    public function remainingToLiquidate(Commitment $commitment): float
    {
        $liquidated = (float) $commitment->liquidations()
            ->whereNotIn('status', ['rejected', 'cancelled', 'rectified'])
            ->sum('net_amount');

        return round($commitment->netEngagedAmount() - $liquidated, 4);
    }

    /**
     * Soumission du dossier préparé au circuit de contrôle : service constaté/certifié ou dossier
     * retourné → « soumis ». Notifie les valideurs. Rétro-compatible : ne change rien au chemin
     * historique createFromCommitment → validate (la validation accepte toujours service_done).
     */
    public function submit(Liquidation $liquidation): Liquidation
    {
        if (! in_array($liquidation->status, ['service_done', 'service_certified', 'in_control', 'returned', 'resubmitted', 'in_calculation'], true)) {
            throw ValidationException::withMessages(['status' => 'Le dossier doit être préparé (service fait) avant soumission.']);
        }

        return DB::transaction(function () use ($liquidation) {
            $old = $liquidation->status;
            $liquidation->update([
                'status' => 'submitted',
                'submitted_at' => $liquidation->submitted_at ?? now(),
            ]);
            $this->workflow->transition($liquidation, 'WF-LIQUIDATION', $old, 'submitted', 'submit', null, 'liquidations.create', 'liquidations.validate');

            return $liquidation->fresh(['commitment.thirdParty']);
        });
    }

    /** Éligibilité à la validation : dossier préparé, soumis ou en cours de contrôle. */
    private function isValidatable(Liquidation $liquidation): bool
    {
        return in_array($liquidation->status, [
            'service_done', 'service_certified', 'in_control', 'submitted', 'resubmitted',
            'technical_control', 'financial_control', 'visa_granted',
        ], true);
    }

    public function validate(Liquidation $liquidation): Liquidation
    {
        if (! $this->isValidatable($liquidation)) {
            throw ValidationException::withMessages(['status' => 'Liquidation non éligible à la validation.']);
        }

        // Séparation des fonctions : le validateur ne peut pas être le créateur de la liquidation.
        $this->sod->assertDistinctActor($liquidation->created_by, Auth::id(), 'la validation');

        $result = DB::transaction(function () use ($liquidation) {
            $old = $liquidation->status;
            $liquidation->update([
                'status' => 'validated',
                'validated_by' => Auth::id(),
                'validated_at' => now(),
            ]);
            $this->workflow->transition($liquidation, 'WF-LIQUIDATION', $old, 'validated', 'validate', 'validate', 'liquidations.validate');

            // Mise à jour de l'exécution de l'engagement : totalement liquidé lorsque le solde à
            // liquider est épuisé (bloque toute nouvelle liquidation) ; sinon on le laisse liquidable.
            $commitment = $liquidation->commitment;
            if ($commitment && in_array($commitment->status, ['approved', 'vised', 'reduced'], true)
                && $this->remainingToLiquidate($commitment) <= 0.0001) {
                $commitment->update(['status' => 'fully_liquidated']);
            }

            return $liquidation->fresh(['commitment.thirdParty']);
        });

        $this->notifyManager($result, 'validated');

        return $result;
    }

    /**
     * COMPTABILISATION (Lot 9) : enregistre la liquidation validée en comptabilité budgétaire.
     * Étape post-visa distincte, préalable à la transmission. Statut « comptabilisée ».
     */
    public function account(Liquidation $liquidation, string $userId): Liquidation
    {
        if ($liquidation->status !== 'validated') {
            throw ValidationException::withMessages(['status' => 'Seule une liquidation validée peut être comptabilisée.']);
        }

        return DB::transaction(function () use ($liquidation) {
            $old = $liquidation->status;
            $liquidation->update(['status' => 'accounted', 'accounted_at' => now()]);
            $this->workflow->transition($liquidation, 'WF-LIQUIDATION', $old, 'accounted', 'account', null, 'liquidations.validate');

            return $liquidation->fresh(['commitment']);
        });
    }

    /**
     * TRANSMISSION à l'ordonnancement (Lot 9) : marque la liquidation transmise (anti double
     * transmission). L'ordonnancement crée ensuite le dossier sans ressaisie à partir de cette
     * liquidation. Acceptée depuis « validée » ou « comptabilisée ».
     */
    public function transmit(Liquidation $liquidation, string $userId): Liquidation
    {
        if (! in_array($liquidation->status, ['validated', 'accounted'], true)) {
            throw ValidationException::withMessages(['status' => 'Seule une liquidation validée/comptabilisée peut être transmise.']);
        }
        if ($liquidation->transmitted_at !== null) {
            throw ValidationException::withMessages(['status' => 'Liquidation déjà transmise à l\'ordonnancement.']);
        }

        return DB::transaction(function () use ($liquidation) {
            $old = $liquidation->status;
            $liquidation->update(['status' => 'transmitted', 'transmitted_at' => now()]);
            $this->workflow->transition($liquidation, 'WF-LIQUIDATION', $old, 'transmitted', 'transmit', null, 'liquidations.validate');

            return $liquidation->fresh(['commitment']);
        });
    }

    /**
     * Liquidation DÉFINITIVE (Lot 6) : arrête le solde d'un engagement en fin d'exécution. Sur une
     * liquidation validée, la marque « définitive » et clôt le cycle de liquidation de l'engagement
     * (plus aucune liquidation possible). La libération éventuelle de la garantie relève d'un acte
     * comptable distinct (les montants d'une liquidation validée restent immuables).
     */
    public function markDefinitive(Liquidation $liquidation, string $userId): Liquidation
    {
        if ($liquidation->status !== 'validated') {
            throw ValidationException::withMessages(['status' => 'Seule une liquidation validée peut être marquée définitive.']);
        }

        return DB::transaction(function () use ($liquidation) {
            // Reclassement en définitive (aucun montant immuable n'est modifié) + clôture du cycle.
            $liquidation->update(['liquidation_type' => 'definitive']);

            $commitment = $liquidation->commitment;
            if ($commitment && in_array($commitment->status, ['approved', 'vised', 'reduced', 'partially_liquidated'], true)) {
                $commitment->update(['status' => 'fully_liquidated']);
            }

            return $liquidation->fresh(['commitment']);
        });
    }

    /**
     * RECTIFICATION (Lot 6) : une liquidation validée est immuable ; toute correction crée une NOUVELLE
     * version rattachée à l'originale (parent + version+1, type « rectificative »). L'originale passe
     * « rectifiée » (verrouillée) et sort du cumul liquidable ; la nouvelle reprend le circuit.
     */
    public function rectify(Liquidation $original, array $data, string $userId): Liquidation
    {
        if ($original->status !== 'validated') {
            throw ValidationException::withMessages(['status' => 'Seule une liquidation validée peut être rectifiée.']);
        }
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de rectification est obligatoire.']);
        }

        return DB::transaction(function () use ($original, $data, $userId) {
            $commitment = Commitment::query()->whereKey($original->commitment_id)->lockForUpdate()->firstOrFail();
            $commitment->loadMissing('exercise');

            // L'originale devient « rectifiée » (immuable, exclue du cumul) AVANT le contrôle de solde.
            $original->update(['status' => 'rectified']);

            // Si l'engagement avait été clôturé (totalement liquidé), on le rouvre pour la nouvelle version.
            if ($commitment->status === 'fully_liquidated') {
                $commitment->update(['status' => 'approved']);
            }

            $gross = (float) ($data['gross_amount'] ?? $original->gross_amount);
            $taxes = max(0, (float) ($data['taxes_amount'] ?? $original->taxes_amount));
            $deductions = max(0, (float) ($data['deductions_amount'] ?? $original->deductions_amount));
            $penalties = max(0, (float) ($data['penalties_amount'] ?? $original->penalties_amount));
            $advances = max(0, (float) ($data['advances_amount'] ?? $original->advances_amount));
            $net = round($gross - $taxes - $deductions - $penalties - $advances, 4);
            if ($net <= 0) {
                throw ValidationException::withMessages(['gross_amount' => 'Le montant net rectifié doit être positif.']);
            }

            // Cumul ≤ net engagé, l'originale rectifiée étant désormais exclue.
            if ($net > $this->remainingToLiquidate($commitment) + 0.001) {
                throw ValidationException::withMessages(['gross_amount' => 'Le montant net rectifié dépasse le solde liquidable de l\'engagement.']);
            }

            $rectified = Liquidation::query()->create([
                'exercise_id' => $original->exercise_id,
                'commitment_id' => $original->commitment_id,
                'need_id' => $original->need_id,
                'supplier_invoice_id' => $original->supplier_invoice_id,
                'parent_liquidation_id' => $original->id,
                'version' => (int) $original->version + 1,
                'liquidation_type' => 'rectificative',
                'reference' => $this->generateReference($commitment->exercise->fiscal_year),
                'invoice_reference' => $original->invoice_reference,
                'invoice_date' => $original->invoice_date,
                'gross_amount' => $gross,
                'taxes_amount' => $taxes,
                'deductions_amount' => $deductions,
                'penalties_amount' => $penalties,
                'advances_amount' => $advances,
                'net_amount' => $net,
                'invoiced_amount' => $gross,
                'eligible_amount' => $gross,
                'accepted_amount' => $gross,
                'currency_id' => $original->currency_id,
                'status' => 'service_done',
                'created_by' => $userId,
                'manager_id' => $userId,
            ]);

            $this->workflow->transition($rectified, 'WF-LIQUIDATION', null, 'service_done', 'created', 'service_done', 'liquidations.create', 'liquidations.validate');

            return $rectified->fresh();
        });
    }

    /**
     * Retour pour correction (motivé) par un contrôleur : le dossier repart au gestionnaire, sans
     * effet sur la chaîne (aucune écriture postée à ce stade). Acteur ≠ créateur (SoD).
     */
    public function returnForCorrection(Liquidation $liquidation, string $reason): Liquidation
    {
        if (! in_array($liquidation->status, ['submitted', 'resubmitted', 'in_control', 'technical_control', 'financial_control', 'service_done', 'service_certified'], true)) {
            throw ValidationException::withMessages(['status' => 'Seule une liquidation en cours de contrôle peut être retournée.']);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de retour est obligatoire.']);
        }
        $this->sod->assertDistinctActor($liquidation->created_by, Auth::id(), 'le retour pour correction');

        $result = DB::transaction(function () use ($liquidation, $reason) {
            $old = $liquidation->status;
            $liquidation->update(['status' => 'returned']);
            $this->workflow->transition($liquidation, 'WF-LIQUIDATION', $old, 'returned', 'return', null, 'liquidations.validate', 'liquidations.create', $reason);

            return $liquidation->fresh();
        });

        $this->notifyManager($result, 'returned', $reason);

        return $result;
    }

    /**
     * Rejet définitif (motivé) : le processus est arrêté. Motif obligatoire, acteur ≠ créateur (SoD).
     */
    public function reject(Liquidation $liquidation, string $reason = ''): Liquidation
    {
        return $this->terminate($liquidation, 'rejected', 'le rejet', $reason);
    }

    /**
     * Refus de visa (motivé) par le contrôleur financier : dossier bloqué. Acteur ≠ créateur (SoD).
     */
    public function refuseVisa(Liquidation $liquidation, string $reason): Liquidation
    {
        if (! $this->isValidatable($liquidation)) {
            throw ValidationException::withMessages(['status' => 'Refus de visa impossible : dossier non éligible au visa.']);
        }

        return $this->terminate($liquidation, 'visa_refused', 'le refus de visa', $reason);
    }

    /**
     * Suspension temporaire (motivée) du traitement. Acteur ≠ créateur (SoD). Le dossier pourra être
     * repris ultérieurement (transition de reprise gérée au fil des lots suivants).
     */
    public function suspend(Liquidation $liquidation, string $reason): Liquidation
    {
        if (in_array($liquidation->status, ['validated', 'accounted', 'transmitted', 'rejected', 'cancelled', 'closed', 'archived'], true)) {
            throw ValidationException::withMessages(['status' => 'Cette liquidation ne peut pas être suspendue dans son état actuel.']);
        }

        return $this->terminate($liquidation, 'suspended', 'la suspension', $reason);
    }

    /**
     * Transition terminale/bloquante motivée (rejet / refus de visa / suspension) : consigne le motif
     * dans l'historique et notifie le gestionnaire. Acteur ≠ créateur (SoD).
     */
    private function terminate(Liquidation $liquidation, string $target, string $label, string $reason): Liquidation
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif est obligatoire.']);
        }
        $this->sod->assertDistinctActor($liquidation->created_by, Auth::id(), $label);

        $result = DB::transaction(function () use ($liquidation, $target, $reason) {
            $liquidation = Liquidation::query()->whereKey($liquidation->getKey())->lockForUpdate()->firstOrFail();
            $old = $liquidation->status;
            $liquidation->update(['status' => $target]);
            $this->workflow->transition($liquidation, 'WF-LIQUIDATION', $old, $target, $target, null, 'liquidations.validate', null, $reason);

            return $liquidation->fresh();
        });

        $this->notifyManager($result, $target, $reason);

        return $result;
    }

    /** Notifie le gestionnaire (ou le créateur) de la décision prise sur la liquidation. */
    private function notifyManager(Liquidation $liquidation, string $decision, ?string $reason = null): void
    {
        $manager = $liquidation->manager()->first()
            ?? User::query()->find($liquidation->created_by);
        if ($manager) {
            Notification::send($manager, new LiquidationDecisionNotification($liquidation->reference, $decision, $reason));
        }
    }
}
