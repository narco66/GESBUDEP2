<?php

namespace App\Reports;

use App\Enums\AnomalyStatus;
use App\Enums\AnomalyType;
use App\Models\Anomaly;
use App\Models\Exercise;
use App\Reports\Contracts\ReportInterface;

/**
 * RPT-ANO-01 — État des anomalies ouvertes (§36, contrôle/audit), par catégorie : nombre ouvertes dont
 * critiques. Alimente le contrôle interne et l'audit.
 */
class AnomaliesReport implements ReportInterface
{
    public function code(): string
    {
        return 'RPT-ANO-01';
    }

    public function title(): string
    {
        return 'État des anomalies ouvertes';
    }

    public function description(): string
    {
        return 'Anomalies ouvertes par catégorie, avec le nombre de cas critiques.';
    }

    public function category(): string
    {
        return 'audit';
    }

    public function permission(): string
    {
        return 'anomaly.view';
    }

    public function generate(Exercise $exercise): array
    {
        $open = Anomaly::query()
            ->where(fn ($q) => $q->where('exercise_id', $exercise->id)->orWhereNull('exercise_id'))
            ->whereIn('status', AnomalyStatus::OPEN)
            ->get();

        $rows = [];
        $totalCount = 0;
        $totalCritical = 0;

        foreach (AnomalyType::cases() as $type) {
            $group = $open->where('category', $type->value);
            if ($group->isEmpty()) {
                continue;
            }
            $count = $group->count();
            $critical = $group->where('severity', 'critical')->count();
            $totalCount += $count;
            $totalCritical += $critical;
            $rows[] = [$type->label(), $count, $critical];
        }

        $rows[] = ['TOTAL', $totalCount, $totalCritical];

        return [
            'headers' => ['Catégorie', 'Ouvertes', 'Critiques'],
            'rows' => $rows,
            'meta' => ['Anomalies ouvertes' => $totalCount],
        ];
    }
}
