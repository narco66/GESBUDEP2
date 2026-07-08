<?php

namespace App\Services\Expenditure;

use App\Models\Need;
use App\Models\NeedVersion;

/**
 * Comparaison AVANT/APRÈS de deux versions d'une expression de besoins (Lot 5, §13). Produit le diff
 * d'en-tête (ancienne/nouvelle valeur), le diff des lignes (ajoutées/modifiées/supprimées) et le delta de
 * montant. `changedFields()` renvoie la liste canonique des champs modifiés, base de la reprise ciblée
 * des validations (Lot 5) et de l'écran de comparaison (Lot 8).
 */
class NeedVersionComparisonService
{
    /** Champs d'en-tête comparés → libellé. */
    private const HEADER_FIELDS = [
        'subject' => 'Objet', 'need_type' => 'Type', 'priority' => 'Priorité',
        'organization_unit_id' => 'Structure', 'beneficiary' => 'Bénéficiaire',
        'budget_line_id' => 'Imputation', 'pap_item_id' => 'Rattachement PAP',
        'currency_id' => 'Devise', 'estimated_amount' => 'Montant',
        'justification' => 'Justification', 'observations' => 'Observations', 'desired_date' => 'Date souhaitée',
    ];

    /**
     * Diff complet entre deux versions.
     *
     * @return array<string, mixed>
     */
    public function compare(NeedVersion $from, NeedVersion $to): array
    {
        $header = [];
        foreach (self::HEADER_FIELDS as $field => $label) {
            $old = (string) ($from->{$field} ?? '');
            $new = (string) ($to->{$field} ?? '');
            if ($old !== $new) {
                $header[] = ['field' => $field, 'label' => $label, 'old' => $from->{$field}, 'new' => $to->{$field}];
            }
        }

        return [
            'header' => $header,
            'lines' => $this->diffLines($from, $to),
            'amount_before' => (float) $from->estimated_amount,
            'amount_after' => (float) $to->estimated_amount,
            'amount_delta' => round((float) $to->estimated_amount - (float) $from->estimated_amount, 4),
        ];
    }

    /**
     * Liste canonique des champs modifiés entre deux versions (clés reconnues par la classification).
     *
     * @return array<int, string>
     */
    public function changedFields(NeedVersion $from, NeedVersion $to): array
    {
        $changed = [];
        foreach (array_keys(self::HEADER_FIELDS) as $field) {
            if ((string) ($from->{$field} ?? '') !== (string) ($to->{$field} ?? '')) {
                $changed[] = $field;
            }
        }

        $lineDiff = $this->diffLines($from, $to);
        if ($lineDiff['added'] !== [] || $lineDiff['modified'] !== [] || $lineDiff['removed'] !== []) {
            $changed[] = 'lines';
        }

        return array_values(array_unique($changed));
    }

    /**
     * Champs modifiés entre une version de référence et l'état COURANT (édité) d'un besoin. Sert à
     * déterminer la reprise des validations après application d'une révision.
     *
     * @return array<int, string>
     */
    public function changedFieldsFromNeed(NeedVersion $from, Need $need): array
    {
        $need->loadMissing('lines');
        $changed = [];

        foreach (array_keys(self::HEADER_FIELDS) as $field) {
            if ((string) ($from->{$field} ?? '') !== (string) ($need->{$field} ?? '')) {
                $changed[] = $field;
            }
        }

        $sig = fn ($l, $amount) => $l->description.'|'.(float) $l->quantity.'|'.(float) $l->unit_price.'|'.$l->budget_line_id;
        $fromLines = $from->lines->map(fn ($l) => $sig($l, $l->amount))->sort()->values()->all();
        $needLines = $need->lines->map(fn ($l) => $sig($l, $l->estimated_amount))->sort()->values()->all();
        if ($fromLines !== $needLines) {
            $changed[] = 'lines';
        }

        return array_values(array_unique($changed));
    }

    /**
     * @return array{added: array<int, mixed>, modified: array<int, mixed>, removed: array<int, mixed>}
     */
    private function diffLines(NeedVersion $from, NeedVersion $to): array
    {
        $sig = fn ($line) => $line->description.'|'.(float) $line->quantity.'|'.(float) $line->unit_price.'|'.$line->budget_line_id;

        $old = $from->lines->keyBy('description');
        $new = $to->lines->keyBy('description');

        $added = $new->keys()->diff($old->keys());
        $removed = $old->keys()->diff($new->keys());
        $modified = $new->keys()->intersect($old->keys())
            ->filter(fn ($desc) => $sig($new[$desc]) !== $sig($old[$desc]));

        return [
            'added' => $added->map(fn ($d) => $new[$d])->values()->all(),
            'modified' => $modified->map(fn ($d) => ['old' => $old[$d], 'new' => $new[$d]])->values()->all(),
            'removed' => $removed->map(fn ($d) => $old[$d])->values()->all(),
        ];
    }
}
