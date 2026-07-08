<?php

namespace App\Services\Budget;

use App\Models\AnnualPerformancePlan;
use App\Models\Budget;
use App\Models\BudgetAllocation;
use App\Models\BudgetLedgerEntry;
use App\Models\BudgetLine;
use App\Models\CommitmentLine;
use App\Models\CreditReservation;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\PapItem;
use Illuminate\Support\Facades\DB;

/**
 * Matérialise le budget rattaché au Plan Annuel de Performance en lignes budgétaires
 * (BudgetLine.pap_item_id renseigné), dans la MÊME version que le budget par nature,
 * afin d'obtenir une vue consolidée : global = budget par nature (hors PAP) + budget PAP.
 *
 * Anti-double-comptage :
 *  - le pilier « 209 » du PAP (assises statutaires) est EXCLU car il figure déjà dans le
 *    budget par nature (chap. 209, hors PAP) ;
 *  - la hiérarchie PAP n'étant pas parfaitement additive, chaque nœud est aplati par son
 *    RÉSIDU (coût du nœud − somme des coûts de ses enfants directs). La somme télescopique
 *    des résidus des sous-arbres 201..206 vaut exactement le total des programmes/projets
 *    (22 365 281 000), sans compter deux fois un crédit porté à la fois par un nœud et ses
 *    enfants.
 */
class PapBudgetLinkService
{
    /** Piliers PAP retenus comme « programmes/projets » (le pilier 209 = assises est exclu). */
    private const PROGRAMME_PILLARS = ['201', '202', '203', '204', '205', '206'];

    private const EXCLUDED_PILLAR = '209';

    /**
     * @return array{lines:int, total:float, excluded_pillar_total:float}
     */
    public function link(?Exercise $exercise = null): array
    {
        $exercise ??= Exercise::current();
        abort_unless($exercise, 422, 'Aucun exercice budgétaire courant.');

        $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
        $version = $budget?->currentVersion;
        abort_unless($version, 422, 'Aucune version de budget courante. Importez d’abord le budget par nature.');

        $pap = AnnualPerformancePlan::query()->where('exercise_id', $exercise->id)->first();
        abort_unless($pap && $pap->current_version_id, 422, 'Aucun Plan Annuel de Performance courant.');

        $items = PapItem::query()
            ->where('pap_version_id', $pap->current_version_id)
            ->with('rbmNode')
            ->get()
            ->filter(fn ($i) => $i->rbmNode !== null);

        // Coût et hiérarchie par nœud RBM.
        $costByNode = [];
        $childrenOf = [];
        $nodeById = [];
        foreach ($items as $item) {
            $node = $item->rbmNode;
            $nodeById[$node->id] = $node;
            $costByNode[$node->id] = (float) $item->planned_cost;
            $childrenOf[$node->parent_id][] = $node->id;
        }

        $rootCode = function (string $id) use ($nodeById): ?string {
            $node = $nodeById[$id] ?? null;
            while ($node && $node->parent_id && isset($nodeById[$node->parent_id])) {
                $node = $nodeById[$node->parent_id];
            }

            return $node?->code;
        };

        $currencyId = Currency::query()->where('code', 'XAF')->value('id') ?? Currency::query()->value('id');
        abort_unless($currencyId, 422, 'Aucune devise configurée.');

        $count = 0;
        $total = 0.0;
        $excludedTotal = 0.0;

        DB::transaction(function () use (
            $items, $version, $costByNode, $childrenOf, $rootCode, $currencyId,
            &$count, &$total, &$excludedTotal
        ) {
            // Idempotence : purge des lignes déjà rattachées au PAP dans cette version.
            $existing = BudgetLine::query()
                ->where('budget_version_id', $version->id)
                ->whereNotNull('pap_item_id')
                ->pluck('id');
            if ($existing->isNotEmpty()) {
                CreditReservation::query()->whereIn('budget_line_id', $existing)->delete();
                CommitmentLine::query()->whereIn('budget_line_id', $existing)->delete();
                BudgetAllocation::query()->whereIn('budget_line_id', $existing)->delete();
                BudgetLedgerEntry::query()->whereIn('budget_line_id', $existing)->delete();
                BudgetLine::query()->whereIn('id', $existing)->delete();
            }

            foreach ($items as $item) {
                $node = $item->rbmNode;
                $root = $rootCode($node->id);

                if ($root === self::EXCLUDED_PILLAR) {
                    // Assises statutaires : déjà comptées dans le budget par nature (hors PAP).
                    if ($node->parent_id === null) {
                        $excludedTotal += (float) $item->planned_cost;
                    }

                    continue;
                }

                if (! in_array($root, self::PROGRAMME_PILLARS, true)) {
                    continue;
                }

                // Résidu = coût du nœud − somme des coûts des enfants directs (aplatissement sans double comptage).
                $childrenSum = 0.0;
                foreach ($childrenOf[$node->id] ?? [] as $childId) {
                    $childrenSum += $costByNode[$childId] ?? 0.0;
                }
                $residual = round((float) $item->planned_cost - $childrenSum, 2);

                if (abs($residual) < 0.5) {
                    continue;
                }

                $isLeaf = empty($childrenOf[$node->id] ?? []);
                $label = $node->label;
                if (! $isLeaf) {
                    $label .= $residual < 0 ? ' (écart de ventilation)' : ' (crédits non ventilés)';
                }

                $line = BudgetLine::query()->create([
                    'budget_version_id' => $version->id,
                    'pap_item_id' => $item->id,
                    'organization_unit_id' => $item->organization_unit_id ?? $node->organization_unit_id,
                    'code' => 'PAP-'.$node->code,
                    'label' => mb_substr($label, 0, 255),
                    'currency_id' => $currencyId,
                ]);

                BudgetAllocation::query()->create([
                    'budget_line_id' => $line->id,
                    'original_amount' => $residual,
                    'revised_amount' => $residual,
                    'status' => 'active',
                ]);

                $count++;
                $total += $residual;
            }
        });

        return ['lines' => $count, 'total' => $total, 'excluded_pillar_total' => $excludedTotal];
    }
}
