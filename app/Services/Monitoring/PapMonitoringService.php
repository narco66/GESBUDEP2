<?php

namespace App\Services\Monitoring;

use App\Models\Exercise;
use App\Models\Indicator;
use App\Models\PapItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Module « Suivi » — Lot 3. Suivi de l'exécution du PAP et de la PERFORMANCE (§7) : exécution FINANCIÈRE
 * (coût prévu vs réalisé des activités) et PHYSIQUE (réalisé/cible des indicateurs, désormais calculable
 * grâce à `indicator_targets`), plus la détection des INCOHÉRENCES combinées (§7.3). Tout est calculé
 * côté serveur depuis les sources (PapItem, Indicator, IndicatorValue, IndicatorTarget).
 */
class PapMonitoringService
{
    /**
     * Exécution consolidée du PAP : financière (coûts) et physique (indicateurs).
     *
     * @return array<string, mixed>
     */
    public function execution(?Exercise $exercise = null): array
    {
        $exercise = $exercise ?? Exercise::current();

        $items = PapItem::query()->get();
        $planned = (float) $items->sum('planned_cost');
        $actual = (float) $items->sum('actual_cost');

        $achievements = collect($this->indicatorsOverview($exercise))
            ->pluck('rate')
            ->filter(fn ($r) => $r !== null);

        return [
            'items_count' => $items->count(),
            'planned_cost' => $planned,
            'actual_cost' => $actual,
            'financial_rate' => $planned > 0 ? round(($actual / $planned) * 100, 2) : 0.0,
            'physical_rate' => $achievements->isNotEmpty() ? round($achievements->avg(), 2) : null,
            'indicators_measured' => $achievements->count(),
        ];
    }

    /**
     * Tableau de bord des indicateurs : référence, cible, réalisé et taux de réalisation par indicateur.
     *
     * @return array<int, array<string, mixed>>
     */
    public function indicatorsOverview(?Exercise $exercise = null): array
    {
        $exercise = $exercise ?? Exercise::current();

        return Indicator::query()
            ->with(['values', 'targets'])
            ->get()
            ->map(function (Indicator $indicator) use ($exercise) {
                $target = $this->latestFor($indicator->targets, $exercise?->id, 'target_value');
                $actual = $this->latestFor($indicator->values, $exercise?->id, 'actual_value');
                $rate = ($target !== null && $target > 0 && $actual !== null) ? round(($actual / $target) * 100, 2) : null;

                return [
                    'id' => $indicator->id,
                    'code' => $indicator->code,
                    'label' => $indicator->label,
                    'baseline' => $indicator->baseline_value !== null ? (float) $indicator->baseline_value : null,
                    'target' => $target,
                    'actual' => $actual,
                    'rate' => $rate,
                    'has_target' => $target !== null,
                    'measured' => $actual !== null,
                ];
            })
            ->all();
    }

    /**
     * Incohérences physique/financière du PAP (§7.3) : activités financées non exécutées, dépassements
     * du budget PAP, indicateurs à cible non renseignés.
     *
     * @return array<int, array<string, string>>
     */
    public function incoherences(?Exercise $exercise = null): array
    {
        $issues = [];

        foreach (PapItem::query()->with('rbmNode')->get() as $item) {
            $planned = (float) $item->planned_cost;
            $actual = (float) $item->actual_cost;
            $label = $item->rbmNode?->label ?? $item->rbmNode?->code ?? 'Activité PAP';

            if ($planned > 0 && $actual <= 0) {
                $issues[] = ['type' => 'funded_not_executed', 'severity' => 'medium', 'label' => $label, 'detail' => 'Activité financée mais non exécutée.'];
            } elseif ($planned > 0 && $actual > $planned) {
                $issues[] = ['type' => 'over_pap_budget', 'severity' => 'high', 'label' => $label, 'detail' => 'Consommation supérieure au budget PAP.'];
            }
        }

        foreach ($this->indicatorsOverview($exercise) as $indicator) {
            if ($indicator['has_target'] && ! $indicator['measured']) {
                $issues[] = ['type' => 'indicator_not_filled', 'severity' => 'low', 'label' => $indicator['label'], 'detail' => 'Indicateur à cible non renseigné.'];
            }
        }

        return $issues;
    }

    /**
     * Dernière valeur d'une collection (targets ou values) pour l'exercice (repli sur toute période).
     *
     * @param  Collection<int, Model>  $collection
     */
    private function latestFor($collection, ?string $exerciseId, string $attribute): ?float
    {
        $scoped = $exerciseId ? $collection->where('exercise_id', $exerciseId) : $collection;
        $pool = $scoped->isNotEmpty() ? $scoped : $collection;

        $latest = $pool->sortByDesc(fn ($m) => $m->recorded_at ?? $m->created_at ?? $m->period_end)->first();

        return $latest ? (float) $latest->{$attribute} : null;
    }
}
