<?php

namespace App\Reports;

use App\Enums\NeedModificationType;
use App\Models\Exercise;
use App\Models\NeedModification;
use App\Reports\Contracts\ReportInterface;

/**
 * RPT-EB-MOD-01 — État des MODIFICATIONS des expressions de besoins (Lot 9, §25). Consolide le journal
 * `need_modifications` par type (retour ciblé, révision, complément, réduction, réouverture, annulation)
 * avec le nombre d'événements appliqués et demandés. Alimente le contrôle interne et l'audit.
 */
class NeedModificationsReport implements ReportInterface
{
    public function code(): string
    {
        return 'RPT-EB-MOD-01';
    }

    public function title(): string
    {
        return 'Modifications des expressions de besoins';
    }

    public function description(): string
    {
        return 'Journal des modifications de besoins par type (révision, complément, réduction, réouverture, annulation, retour).';
    }

    public function category(): string
    {
        return 'depense';
    }

    public function permission(): string
    {
        return 'needs.audit.view';
    }

    public function generate(Exercise $exercise): array
    {
        $modifications = NeedModification::query()
            ->whereHas('need', fn ($q) => $q->where('exercise_id', $exercise->id))
            ->get();

        $rows = [];
        $totalAll = 0;
        $appliedAll = 0;
        $requestedAll = 0;

        foreach (NeedModificationType::cases() as $type) {
            $group = $modifications->where('type', $type->value);
            if ($group->isEmpty()) {
                continue;
            }
            $total = $group->count();
            $applied = $group->where('status', 'applied')->count();
            $requested = $group->where('status', 'requested')->count();
            $totalAll += $total;
            $appliedAll += $applied;
            $requestedAll += $requested;
            $rows[] = [$type->label(), $total, $applied, $requested];
        }

        $rows[] = ['TOTAL', $totalAll, $appliedAll, $requestedAll];

        return [
            'headers' => ['Type de modification', 'Total', 'Appliquées', 'Demandées'],
            'rows' => $rows,
            'meta' => ['Modifications enregistrées' => $totalAll],
        ];
    }
}
