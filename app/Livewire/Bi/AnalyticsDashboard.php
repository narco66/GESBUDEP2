<?php

namespace App\Livewire\Bi;

use App\Models\Exercise;
use App\Services\Analytics\BiAnalyticsService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Analytique BI — GESBUDEP')]
class AnalyticsDashboard extends Component
{
    public function mount(): void
    {
        $this->authorize('bi.view');
    }

    public function render(BiAnalyticsService $analytics)
    {
        $exercise = Exercise::current();
        $summary = $exercise ? $analytics->summary($exercise) : null;

        return view('livewire.bi.analytics-dashboard', [
            'exercise' => $exercise,
            'summary' => $summary,
        ]);
    }
}
