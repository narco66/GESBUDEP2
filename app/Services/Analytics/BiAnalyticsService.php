<?php

namespace App\Services\Analytics;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Document;
use App\Models\Exercise;
use App\Models\FundingSource;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\PapItem;
use App\Models\Payment;
use App\Models\RbmNode;
use App\Models\ThirdParty;
use App\Models\WorkflowInstance;
use App\Services\Budget\BudgetLedgerService;

class BiAnalyticsService
{
    public function __construct(private readonly BudgetLedgerService $ledger) {}

    /** @return array<int, array{month: string, label: string, amount: float, count: int}> */
    public function monthlyPaymentTrend(Exercise $exercise): array
    {
        $payments = Payment::query()
            ->where('exercise_id', $exercise->id)
            ->whereIn('status', ['executed', 'reconciled'])
            ->whereNotNull('payment_date')
            ->get(['payment_date', 'amount']);

        return $payments
            ->groupBy(fn (Payment $p) => $p->payment_date->format('Y-m'))
            ->sortKeys()
            ->map(fn ($group, $month) => [
                'month' => $month,
                'label' => $this->monthLabel($month),
                'amount' => (float) $group->sum('amount'),
                'count' => $group->count(),
            ])
            ->values()
            ->all();
    }

    /** @return array<int, array{partner: string, amount: float, count: int}> */
    public function topThirdParties(Exercise $exercise, int $limit = 8): array
    {
        return Commitment::query()
            ->where('commitments.exercise_id', $exercise->id)
            ->whereIn('commitments.status', ['approved', 'vised', 'closed'])
            ->join('third_parties', 'third_parties.id', '=', 'commitments.third_party_id')
            ->selectRaw('third_parties.legal_name as partner, SUM(commitments.total_amount) as total, COUNT(*) as cnt')
            ->groupBy('third_parties.legal_name')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'partner' => $r->partner,
                'amount' => (float) $r->total,
                'count' => (int) $r->cnt,
            ])->all();
    }

    /** @return array<int, array{source: string, revised: float, paid: float, rate: float}> */
    public function executionByFundingSource(Exercise $exercise): array
    {
        $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
        if (! $budget?->currentVersion) {
            return [];
        }

        $lines = BudgetLine::query()
            ->where('budget_version_id', $budget->currentVersion->id)
            ->with('fundingSource')
            ->get()
            ->groupBy('funding_source_id');

        return $lines->map(function ($group) {
            $source = $group->first()->fundingSource;
            $revised = 0;
            $paid = 0;

            foreach ($group as $line) {
                $b = $this->ledger->lineBalances($line);
                $revised += $b['revised'];
                $paid += $b['paid'];
            }

            return [
                'source' => $source?->label ?? 'Non affecté',
                'revised' => $revised,
                'paid' => $paid,
                'rate' => $revised > 0 ? round(($paid / $revised) * 100, 1) : 0,
            ];
        })->sortByDesc('revised')->values()->all();
    }

    /** @return array<int, array{workflow: string, entity: string, step: string, days_pending: int}> */
    public function workflowBottlenecks(Exercise $exercise, int $limit = 10): array
    {
        return WorkflowInstance::query()
            ->where('status', 'active')
            ->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))
            ->with(['model', 'currentStep'])
            ->orderBy('started_at')
            ->limit($limit)
            ->get()
            ->map(fn ($w) => [
                'workflow' => $w->model?->label ?? $w->model?->code ?? '—',
                'entity' => class_basename($w->entity_type ?? '').' · '.substr($w->entity_id ?? '', 0, 8),
                'step' => $w->currentStep?->label ?? '—',
                'days_pending' => $w->started_at ? (int) $w->started_at->diffInDays(now()) : 0,
            ])->all();
    }

    public function summary(Exercise $exercise): array
    {
        $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
        $totals = $budget?->currentVersion
            ? $this->ledger->versionTotals($budget->currentVersion->id)
            : ['revised' => 0, 'engaged' => 0, 'paid' => 0, 'available' => 0];

        return [
            'totals' => $totals,
            'monthly_payments' => $this->monthlyPaymentTrend($exercise),
            'top_partners' => $this->topThirdParties($exercise, 5),
            'by_funding_source' => $this->executionByFundingSource($exercise),
            'bottlenecks' => $this->workflowBottlenecks($exercise, 5),
        ];
    }

    /**
     * Évolution mensuelle Engagé / Liquidé / Payé (montants) pour l'exercice.
     * Agrégat d'affichage en lecture seule.
     *
     * @return array{labels: array<int, string>, engaged: array<int, float>, liquidated: array<int, float>, paid: array<int, float>}
     */
    public function monthlyExecutionTrend(Exercise $exercise): array
    {
        $engaged = Commitment::query()
            ->where('exercise_id', $exercise->id)
            ->whereIn('status', ['approved', 'vised', 'closed'])
            ->whereNotNull('commitment_date')
            ->get(['commitment_date', 'total_amount'])
            ->groupBy(fn (Commitment $c) => $c->commitment_date->format('Y-m'))
            ->map(fn ($g) => (float) $g->sum('total_amount'));

        $liquidated = Liquidation::query()
            ->where('exercise_id', $exercise->id)
            ->where('status', 'validated')
            ->whereNotNull('invoice_date')
            ->get(['invoice_date', 'net_amount'])
            ->groupBy(fn (Liquidation $l) => $l->invoice_date->format('Y-m'))
            ->map(fn ($g) => (float) $g->sum('net_amount'));

        $paid = Payment::query()
            ->where('exercise_id', $exercise->id)
            ->whereIn('status', ['executed', 'reconciled'])
            ->whereNotNull('payment_date')
            ->get(['payment_date', 'amount'])
            ->groupBy(fn (Payment $p) => $p->payment_date->format('Y-m'))
            ->map(fn ($g) => (float) $g->sum('amount'));

        $months = collect([$engaged, $liquidated, $paid])
            ->flatMap(fn ($s) => $s->keys())
            ->unique()->sort()->values();

        return [
            'labels' => $months->map(fn ($m) => $this->monthLabel($m))->all(),
            'engaged' => $months->map(fn ($m) => $engaged[$m] ?? 0)->all(),
            'liquidated' => $months->map(fn ($m) => $liquidated[$m] ?? 0)->all(),
            'paid' => $months->map(fn ($m) => $paid[$m] ?? 0)->all(),
        ];
    }

    /**
     * Répartition de l'exécution (engagé) par pilier stratégique (nœud RBM de
     * niveau « impact »). Les lignes sans rattachement PAP → « Non rattaché ».
     *
     * @return array<int, array{pillar: string, engaged: float}>
     */
    public function executionByPillar(Exercise $exercise): array
    {
        $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
        if (! $budget?->currentVersion) {
            return [];
        }

        // Carte des nœuds RBM pour remonter jusqu'au pilier (impact) sans N+1.
        $nodes = RbmNode::query()->with('nodeType')->get()->keyBy('id');

        $pillarOf = function (?RbmNode $node) use ($nodes): string {
            $guard = 0;
            while ($node && ($node->nodeType?->level_no ?? 1) > 1 && $node->parent_id && $guard++ < 10) {
                $node = $nodes[$node->parent_id] ?? null;
            }

            return $node?->label ?? 'Non rattaché';
        };

        $lines = BudgetLine::query()
            ->where('budget_version_id', $budget->currentVersion->id)
            ->with('papItem')
            ->get();

        return $lines->groupBy(function (BudgetLine $line) use ($pillarOf, $nodes) {
            $node = $line->papItem?->rbm_node_id ? ($nodes[$line->papItem->rbm_node_id] ?? null) : null;

            return $pillarOf($node);
        })->map(function ($group, $pillar) {
            $engaged = 0;
            foreach ($group as $line) {
                $engaged += $this->ledger->lineBalances($line)['engaged'];
            }

            return ['pillar' => $pillar, 'engaged' => (float) $engaged];
        })->filter(fn ($row) => $row['engaged'] > 0)->sortByDesc('engaged')->values()->all();
    }

    /**
     * N documents les plus récents de la GED.
     *
     * @return array<int, array{title: string, type: ?string, filename: ?string, date: ?\Illuminate\Support\Carbon}>
     */
    public function recentDocuments(?Exercise $exercise, int $limit = 5): array
    {
        return Document::query()
            ->where('status', 'active')
            ->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))
            ->with(['documentType', 'versions'])
            ->latest('created_at')
            ->limit($limit)
            ->get()
            ->map(fn (Document $d) => [
                'title' => $d->title,
                'type' => $d->documentType?->label,
                'filename' => $d->versions->first()?->original_name,
                'date' => $d->created_at,
            ])->all();
    }

    /**
     * Alertes métier dérivées (dossiers en attente d'action) pour l'exercice.
     *
     * @return array<int, array{label: string, count: int, severity: string, route: ?string}>
     */
    public function derivedAlerts(Exercise $exercise): array
    {
        $alerts = [];

        $pendingNeeds = Need::query()->where('exercise_id', $exercise->id)
            ->whereIn('status', ['submitted', 'in_review'])->count();
        if ($pendingNeeds > 0) {
            $alerts[] = ['label' => 'expression(s) de besoin en attente de validation', 'count' => $pendingNeeds, 'severity' => 'warning', 'route' => 'depense.besoins'];
        }

        $reserved = Commitment::query()->where('exercise_id', $exercise->id)
            ->where('status', 'reserved')->count();
        if ($reserved > 0) {
            $alerts[] = ['label' => 'engagement(s) réservé(s) à finaliser', 'count' => $reserved, 'severity' => 'info', 'route' => 'depense.engagements'];
        }

        $pendingLiq = Liquidation::query()->where('exercise_id', $exercise->id)
            ->whereIn('status', ['service_done', 'in_control'])->count();
        if ($pendingLiq > 0) {
            $alerts[] = ['label' => 'liquidation(s) en attente de contrôle', 'count' => $pendingLiq, 'severity' => 'danger', 'route' => 'depense.liquidations'];
        }

        return $alerts;
    }

    /**
     * Activités PAP en retard (échéance dépassée, non terminées).
     * Réserve : dépend de pap_items.end_date, souvent non renseigné.
     *
     * @return array<int, array{code: ?string, label: ?string, end_date: ?\Illuminate\Support\Carbon, days_late: int}>
     */
    public function lateActivities(?Exercise $exercise, int $limit = 5): array
    {
        return PapItem::query()
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', now()->toDateString())
            ->whereNotIn('status', ['done', 'closed', 'completed'])
            ->when($exercise, fn ($q) => $q->whereHas('papVersion.pap', fn ($p) => $p->where('exercise_id', $exercise->id)))
            ->with('rbmNode')
            ->get()
            ->map(fn (PapItem $p) => [
                'code' => $p->rbmNode?->code,
                'label' => $p->rbmNode?->label,
                'end_date' => $p->end_date,
                'days_late' => (int) $p->end_date->diffInDays(now()),
            ])
            ->sortByDesc('days_late')
            ->take($limit)
            ->values()
            ->all();
    }

    private function monthLabel(string $ym): string
    {
        [$y, $m] = explode('-', $ym);

        return match ((int) $m) {
            1 => 'Jan', 2 => 'Fév', 3 => 'Mar', 4 => 'Avr', 5 => 'Mai', 6 => 'Juin',
            7 => 'Juil', 8 => 'Aoû', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Déc',
            default => $ym,
        }.' '.$y;
    }
}
