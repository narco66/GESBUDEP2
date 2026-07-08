<?php

namespace App\Services\Budget;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\OrganizationUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Filtrage partagé des lignes budgétaires (page /budget/lignes ET exports),
 * afin que les données exportées soient exactement celles affichées.
 */
class BudgetLineFilter
{
    /**
     * @param  array<string,mixed>  $filters  exercice, type, dept, dir, svc, activite, source, statut, q
     * @return array{exercise: ?Exercise, version: mixed, lines: Collection}
     */
    public function apply(array $filters): array
    {
        $exercise = ! empty($filters['exercice'])
            ? Exercise::query()->find($filters['exercice'])
            : Exercise::current();

        $budget = $exercise
            ? Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first()
            : null;
        $version = $budget?->currentVersion;

        if (! $version) {
            return ['exercise' => $exercise, 'version' => null, 'lines' => collect()];
        }

        $query = BudgetLine::query()
            ->where('budget_version_id', $version->id)
            ->with(['allocation', 'economicItem', 'organizationUnit', 'fundingSource', 'papItem.rbmNode']);

        $type = $filters['type'] ?? 'all';
        if ($type === 'pap') {
            $query->whereNotNull('pap_item_id');
        } elseif ($type === 'hors_pap') {
            $query->whereNull('pap_item_id');
        }

        $orgUnit = $filters['svc'] ?? null ?: ($filters['dir'] ?? null) ?: ($filters['dept'] ?? null);
        if ($orgUnit) {
            $query->whereIn('organization_unit_id', $this->subtreeIds($orgUnit));
        }

        if (! empty($filters['activite'])) {
            $query->where('pap_item_id', $filters['activite']);
        }
        if (! empty($filters['source'])) {
            $query->where('funding_source_id', $filters['source']);
        }
        if (! empty($filters['statut'])) {
            $query->whereHas('allocation', fn ($q) => $q->where('status', $filters['statut']));
        }
        if (! empty($filters['q'])) {
            $q = $filters['q'];
            $query->where(function ($sub) use ($q) {
                $sub->where('code', 'like', "%$q%")->orWhere('label', 'like', "%$q%");
            });
        }

        $lines = $query->orderBy('code')->get();
        $this->attachBalances($lines);

        return ['exercise' => $exercise, 'version' => $version, 'lines' => $lines];
    }

    /** Attache les soldes (révisé/exécuté/disponible) via 2 requêtes groupées. */
    private function attachBalances(Collection $lines): void
    {
        $lineIds = $lines->pluck('id')->all();
        if (empty($lineIds)) {
            return;
        }

        $ledgerAgg = DB::table('budget_ledger_entries')
            ->whereIn('budget_line_id', $lineIds)
            ->selectRaw('budget_line_id, entry_type, SUM(debit) as debit, SUM(credit) as credit')
            ->groupBy('budget_line_id', 'entry_type')
            ->get()
            ->groupBy('budget_line_id');

        $resAgg = DB::table('credit_reservations')
            ->whereIn('budget_line_id', $lineIds)
            ->where('status', 'active')
            ->selectRaw('budget_line_id, SUM(amount - released_amount) as reserved')
            ->groupBy('budget_line_id')
            ->get()
            ->keyBy('budget_line_id');

        foreach ($lines as $line) {
            $entries = $ledgerAgg->get($line->id, collect());
            $sum = fn ($t, $c) => (float) $entries->where('entry_type', $t)->sum($c);
            $revised = (float) ($line->allocation?->revised_amount ?? 0);
            $executed = $sum('engagement', 'debit');
            $reserved = (float) ($resAgg->get($line->id)?->reserved ?? 0);
            $available = max(0, $revised - $executed - $reserved - $sum('transfer_out', 'debit') + $sum('transfer_in', 'credit'));

            $line->is_pap = $line->pap_item_id !== null;
            $line->bal_revised = $revised;
            $line->bal_executed = $executed;
            $line->bal_available = $available;
        }
    }

    private function subtreeIds(string $unitId): array
    {
        $ids = [$unitId];
        $queue = [$unitId];
        while ($queue) {
            $children = OrganizationUnit::query()->whereIn('parent_id', $queue)->pluck('id')->all();
            $queue = array_values(array_diff($children, $ids));
            $ids = array_merge($ids, $queue);
        }

        return $ids;
    }
}
