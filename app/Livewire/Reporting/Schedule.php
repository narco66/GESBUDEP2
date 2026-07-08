<?php

namespace App\Livewire\Reporting;

use App\Models\Exercise;
use App\Models\ReportSchedule;
use App\Reports\ReportRegistry;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Programmer un rapport — GESBUDEP')]
class Schedule extends Component
{
    public string $code;

    public string $frequency = 'monthly';

    public string $format = 'pdf';

    public function mount(string $code, ReportRegistry $registry): void
    {
        $this->authorize('reports.schedule');
        $this->code = $code;
        $report = $registry->get($code);
        $this->authorize($report->permission());
    }

    public function save(): void
    {
        $this->authorize('reports.schedule');

        $exercise = Exercise::current();
        if (! $exercise) {
            session()->flash('error', 'Aucun exercice courant.');

            return;
        }

        $this->validate([
            'frequency' => 'required|in:daily,weekly,monthly,quarterly',
            'format' => 'required|in:pdf,csv',
        ]);

        ReportSchedule::query()->create([
            'exercise_id' => $exercise->id,
            'report_code' => $this->code,
            'frequency' => $this->frequency,
            'format' => $this->format,
            'next_run_at' => now()->addMonth(),
            'is_active' => true,
            'created_by' => auth()->id(),
        ]);

        session()->flash('success', 'Planification enregistrée.');
        $this->redirect(route('reporting.index'), navigate: true);
    }

    public function render(ReportRegistry $registry)
    {
        return view('livewire.reporting.schedule', [
            'report' => $registry->get($this->code),
        ]);
    }
}
