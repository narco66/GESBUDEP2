<?php

namespace App\Livewire\Depense;

use App\Models\Commitment;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Services\Analytics\BiAnalyticsService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Chaîne de la dépense — GESBUDEP')]
class Overview extends Component
{
    public function mount(): void
    {
        $this->authorize('dashboard.view');
    }

    public function render()
    {
        $exercise = Exercise::current();

        $needStats = ['total' => 0, 'draft' => 0, 'submitted' => 0, 'approved' => 0, 'transformed' => 0];
        $commitmentStats = ['total' => 0, 'draft' => 0, 'reserved' => 0, 'approved' => 0];
        $liquidationStats = ['total' => 0, 'pending' => 0, 'validated' => 0];
        $paymentStats = ['orders' => 0, 'issued' => 0, 'transmitted' => 0, 'taken_charge' => 0, 'paid' => 0, 'reconciled' => 0, 'paid_amount' => 0];

        if ($exercise) {
            $needs = Need::query()->where('exercise_id', $exercise->id);
            $needStats['total'] = (clone $needs)->count();
            $needStats['draft'] = (clone $needs)->where('status', 'draft')->count();
            $needStats['submitted'] = (clone $needs)->whereIn('status', ['submitted', 'in_review'])->count();
            $needStats['approved'] = (clone $needs)->where('status', 'approved')->count();
            $needStats['transformed'] = (clone $needs)->where('status', 'transformed')->count();

            $commitments = Commitment::query()->where('exercise_id', $exercise->id);
            $commitmentStats['total'] = (clone $commitments)->count();
            $commitmentStats['draft'] = (clone $commitments)->whereIn('status', ['draft', 'in_control'])->count();
            $commitmentStats['reserved'] = (clone $commitments)->where('status', 'reserved')->count();
            $commitmentStats['approved'] = (clone $commitments)->whereIn('status', ['approved', 'vised'])->count();

            $liquidations = Liquidation::query()->where('exercise_id', $exercise->id);
            $liquidationStats['total'] = (clone $liquidations)->count();
            $liquidationStats['pending'] = (clone $liquidations)->whereIn('status', ['service_done', 'in_control'])->count();
            $liquidationStats['validated'] = (clone $liquidations)->where('status', 'validated')->count();

            $paymentStats['orders'] = PaymentOrder::query()->where('exercise_id', $exercise->id)->count();
            $paymentStats['issued'] = PaymentOrder::query()->where('exercise_id', $exercise->id)->where('status', 'issued')->count();
            // Étapes de la chaîne comptable (Lot 9) : transmis au comptable et pris en charge.
            $paymentStats['transmitted'] = PaymentOrder::query()->where('exercise_id', $exercise->id)->whereIn('status', ['transmitted', 'received', 'accounting_control'])->count();
            $paymentStats['taken_charge'] = PaymentOrder::query()->where('exercise_id', $exercise->id)->where('status', 'taken_charge')->count();
            $paymentStats['paid'] = Payment::query()->where('exercise_id', $exercise->id)->whereIn('status', ['executed', 'accounted', 'reconciled', 'paid'])->count();
            $paymentStats['reconciled'] = Payment::query()->where('exercise_id', $exercise->id)->where('status', 'reconciled')->count();
            $paymentStats['paid_amount'] = (float) Payment::query()->where('exercise_id', $exercise->id)->whereIn('status', ['executed', 'accounted', 'reconciled', 'paid'])->sum('amount');
        }

        // Agrégats d'affichage (lecture seule) — voir BiAnalyticsService.
        $bi = app(BiAnalyticsService::class);
        $monthly = $exercise ? $bi->monthlyExecutionTrend($exercise) : ['labels' => [], 'engaged' => [], 'liquidated' => [], 'paid' => []];
        $alerts = $exercise ? $bi->derivedAlerts($exercise) : [];

        return view('livewire.depense.overview', [
            'exercise' => $exercise,
            'needStats' => $needStats,
            'commitmentStats' => $commitmentStats,
            'liquidationStats' => $liquidationStats,
            'paymentStats' => $paymentStats,
            'monthly' => $monthly,
            'alerts' => $alerts,
        ]);
    }
}
