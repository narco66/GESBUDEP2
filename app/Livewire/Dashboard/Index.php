<?php

namespace App\Livewire\Dashboard;

use App\Models\Budget;
use App\Models\Commitment;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\PaymentOrder;
use App\Services\Analytics\BiAnalyticsService;
use App\Services\Budget\BudgetLedgerService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Tableau de bord — GESBUDEP')]
class Index extends Component
{
    public function render()
    {
        $exercise = Exercise::current();
        $ledger = app(BudgetLedgerService::class);

        $split = [
            'hors_pap' => ['revised' => 0, 'engaged' => 0, 'paid' => 0, 'executed' => 0, 'available' => 0, 'rate' => 0],
            'pap' => ['revised' => 0, 'engaged' => 0, 'paid' => 0, 'executed' => 0, 'available' => 0, 'rate' => 0],
            'global' => ['revised' => 0, 'engaged' => 0, 'paid' => 0, 'executed' => 0, 'available' => 0, 'rate' => 0],
        ];
        $liquidated = 0.0;
        $ordonnanced = 0.0;
        $pendingNeeds = 0;
        $reservedCommitments = 0;

        if ($exercise) {
            $budget = Budget::query()
                ->where('exercise_id', $exercise->id)
                ->with('currentVersion')
                ->first();

            if ($budget?->currentVersion) {
                $split = $ledger->partitionedTotals($budget->currentVersion->id);
            }

            $liquidated = (float) Liquidation::query()
                ->where('exercise_id', $exercise->id)
                ->where('status', 'validated')
                ->sum('net_amount');

            $ordonnanced = (float) PaymentOrder::query()
                ->where('exercise_id', $exercise->id)
                ->whereIn('status', ['transmitted', 'issued', 'paid', 'executed'])
                ->sum('ordered_amount');

            $pendingNeeds = Need::query()
                ->where('exercise_id', $exercise->id)
                ->whereIn('status', ['submitted', 'in_review'])
                ->count();

            $reservedCommitments = Commitment::query()
                ->where('exercise_id', $exercise->id)
                ->where('status', 'reserved')
                ->count();
        }

        // Agrégats d'affichage (lecture seule) — voir BiAnalyticsService.
        $bi = app(BiAnalyticsService::class);
        $monthly = $exercise ? $bi->monthlyExecutionTrend($exercise) : ['labels' => [], 'engaged' => [], 'liquidated' => [], 'paid' => []];
        $bySource = $exercise ? $bi->executionByFundingSource($exercise) : [];
        $recentDocuments = $exercise ? $bi->recentDocuments($exercise, 5) : [];
        $alerts = $exercise ? $bi->derivedAlerts($exercise) : [];

        $g = $split['global'];
        $pct = fn ($v) => number_format((float) $v, 2, ',', ' ').' %';

        // 11 indicateurs demandés, regroupés par famille.
        $budgetCards = [
            ['label' => 'Budget hors PAP', 'value' => $split['hors_pap']['revised'], 'sub' => 'Budget par nature', 'color' => 'primary', 'icon' => 'database'],
            ['label' => 'Budget PAP', 'value' => $split['pap']['revised'], 'sub' => 'Plan Annuel de Performance', 'color' => 'teal', 'icon' => 'briefcase'],
            ['label' => 'Budget global', 'value' => $g['revised'], 'sub' => 'Consolidé (hors PAP + PAP)', 'color' => 'info', 'icon' => 'bank'],
        ];

        $execCards = [
            ['label' => 'Montant engagé', 'value' => $g['engaged'], 'sub' => $pct($g['rate']).' du budget', 'color' => 'violet', 'icon' => 'briefcase'],
            ['label' => 'Montant liquidé', 'value' => $liquidated, 'sub' => 'Liquidations validées', 'color' => 'amber', 'icon' => 'clipboard'],
            ['label' => 'Montant ordonnancé', 'value' => $ordonnanced, 'sub' => 'Ordres de paiement émis', 'color' => 'warning', 'icon' => 'report'],
            ['label' => 'Montant payé', 'value' => $g['paid'], 'sub' => 'Décaissements', 'color' => 'teal', 'icon' => 'wallet'],
            ['label' => 'Solde disponible', 'value' => $g['available'], 'sub' => 'Crédits restants', 'color' => 'success', 'icon' => 'check-circle'],
        ];

        $rateCards = [
            ['label' => "Taux d'exécution hors PAP", 'value' => $split['hors_pap']['rate'], 'color' => 'primary'],
            ['label' => "Taux d'exécution PAP", 'value' => $split['pap']['rate'], 'color' => 'teal'],
            ['label' => "Taux d'exécution global", 'value' => $g['rate'], 'color' => 'info'],
        ];

        return view('livewire.dashboard.index', [
            'exercise' => $exercise,
            'monthly' => $monthly,
            'bySource' => $bySource,
            'recentDocuments' => $recentDocuments,
            'alerts' => $alerts,
            'budgetCards' => $budgetCards,
            'execCards' => $execCards,
            'rateCards' => $rateCards,
            'split' => $split,
            'liquidated' => $liquidated,
            'ordonnanced' => $ordonnanced,
            'pendingActions' => $pendingNeeds + $reservedCommitments,
        ]);
    }
}
