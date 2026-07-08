<?php

namespace App\Services\Expenditure;

use App\Models\Liquidation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Calcul financier CÔTÉ SERVEUR de la liquidation (Lot 5). À partir du montant brut liquidable,
 * applique — depuis le RÉFÉRENTIEL de taux (aucun taux codé en dur) ou via des surcharges saisies —
 * la retenue de TVA à la source, les retenues (garantie/fiscale/sociale), les pénalités (plafonnées),
 * la récupération d'avance (cumul ≤ avance initiale) puis avoirs et remises, pour arrêter le montant
 * net à payer (jamais négatif). N'opère que sur une liquidation non verrouillée (avant validation).
 */
class LiquidationCalculationService
{
    /** Statuts verrouillés : le calcul est figé après validation (immuabilité, cf. Liquidation). */
    private const LOCKED = ['validated', 'accounted', 'transmitted', 'partially_ordered', 'fully_ordered', 'rejected', 'visa_refused', 'cancelled', 'closed', 'archived'];

    public function __construct(
        private readonly TaxWithholdingService $rates,
    ) {}

    /**
     * @param  array{tva_rate?: float|int, rg_rate?: float|int, rf_rate?: float|int, rs_rate?: float|int, penalty_days?: float|int, penalty_rate?: float|int, penalties_amount?: float|int, penalty_cap?: float|int, advance_recovery?: float|int, credit_notes_amount?: float|int, discounts_amount?: float|int}  $data
     */
    public function apply(Liquidation $liquidation, array $data, string $userId): Liquidation
    {
        if (in_array($liquidation->status, self::LOCKED, true)) {
            throw ValidationException::withMessages(['status' => 'Le calcul est figé : la liquidation est verrouillée.']);
        }

        $liquidation->loadMissing('commitment');
        $at = $liquidation->invoice_date ?? now();
        $base = (float) $liquidation->gross_amount; // montant brut liquidable

        // Taux depuis le référentiel (surcharge possible par saisie), en %.
        $tvaRate = (float) ($data['tva_rate'] ?? $this->rates->rate('TVA', $at));
        $rgRate = (float) ($data['rg_rate'] ?? $this->rates->rate('RG', $at));
        $rfRate = (float) ($data['rf_rate'] ?? $this->rates->rate('RF', $at));
        $rsRate = (float) ($data['rs_rate'] ?? $this->rates->rate('RS', $at));

        $taxes = round($base * max(0, $tvaRate) / 100, 4);
        $rg = round($base * max(0, $rgRate) / 100, 4);
        $rf = round($base * max(0, $rfRate) / 100, 4);
        $rs = round($base * max(0, $rsRate) / 100, 4);
        $retentions = round($rg + $rf + $rs, 4);

        // Pénalités : soit jours × taux journalier (référentiel), soit montant saisi ; plafonnées.
        if (isset($data['penalty_days'])) {
            $penRate = (float) ($data['penalty_rate'] ?? $this->rates->rate('PEN', $at));
            $penalties = round($base * max(0, $penRate) / 100 * max(0, (float) $data['penalty_days']), 4);
        } else {
            $penalties = max(0, (float) ($data['penalties_amount'] ?? $liquidation->penalties_amount));
        }
        if (isset($data['penalty_cap'])) {
            $penalties = min($penalties, max(0, (float) $data['penalty_cap']));
        }

        // Récupération d'avance : le cumul récupéré ne doit pas dépasser l'avance initiale (engagement).
        $recovery = max(0, (float) ($data['advance_recovery'] ?? $liquidation->advances_amount));
        $advanceCeiling = (float) ($liquidation->commitment?->advances_amount ?? 0);
        if ($advanceCeiling > 0) {
            $alreadyRecovered = (float) Liquidation::query()
                ->where('commitment_id', $liquidation->commitment_id)
                ->whereKeyNot($liquidation->getKey())
                ->whereNotIn('status', ['rejected', 'cancelled'])
                ->sum('advances_amount');
            if ($alreadyRecovered + $recovery > $advanceCeiling + 0.01) {
                throw ValidationException::withMessages([
                    'advance_recovery' => 'La récupération cumulée dépasse l\'avance initiale de l\'engagement ('.number_format($advanceCeiling, 0, ',', ' ').').',
                ]);
            }
        }

        $creditNotes = max(0, (float) ($data['credit_notes_amount'] ?? $liquidation->credit_notes_amount));
        $discounts = max(0, (float) ($data['discounts_amount'] ?? $liquidation->discounts_amount));

        // Montant net à payer = brut − TVA retenue − retenues − pénalités − avances récupérées − avoirs − remises.
        $net = round($base - $taxes - $retentions - $penalties - $recovery - $creditNotes - $discounts, 4);
        if ($net < 0) {
            throw ValidationException::withMessages(['net_amount' => 'Le montant net à payer ne peut pas être négatif : les déductions dépassent le montant brut.']);
        }

        return DB::transaction(function () use ($liquidation, $taxes, $rg, $rf, $rs, $retentions, $penalties, $recovery, $creditNotes, $discounts, $net) {
            $liquidation->update([
                'taxes_amount' => $taxes,
                'retention_guarantee' => $rg,
                'retention_fiscal' => $rf,
                'retention_social' => $rs,
                'deductions_amount' => $retentions, // cumul des retenues (compatibilité formule historique)
                'penalties_amount' => $penalties,
                'advances_amount' => $recovery,
                'credit_notes_amount' => $creditNotes,
                'discounts_amount' => $discounts,
                'net_amount' => $net,
            ]);

            return $liquidation->fresh();
        });
    }
}
