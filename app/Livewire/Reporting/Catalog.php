<?php

namespace App\Livewire\Reporting;

use App\Models\Exercise;
use App\Models\ReportRun;
use App\Reports\ReportRegistry;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Reporting & États — GESBUDEP')]
class Catalog extends Component
{
    public string $categoryFilter = '';

    public function mount(): void
    {
        $this->authorize('reports.view');
    }

    public function render(ReportRegistry $registry)
    {
        $reports = $registry->all()->filter(function ($report) {
            if ($this->categoryFilter && $report->category() !== $this->categoryFilter) {
                return false;
            }

            return auth()->user()->can($report->permission());
        });

        $recentRuns = Exercise::current()
            ? ReportRun::query()
                ->where('exercise_id', Exercise::current()->id)
                ->latest('generated_at')
                ->limit(8)
                ->get()
            : collect();

        return view('livewire.reporting.catalog', [
            'reports' => $reports,
            'recentRuns' => $recentRuns,
        ]);
    }
}
