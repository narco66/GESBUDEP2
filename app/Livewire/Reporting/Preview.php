<?php

namespace App\Livewire\Reporting;

use App\Models\Exercise;
use App\Reports\ReportRegistry;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Aperçu rapport — GESBUDEP')]
class Preview extends Component
{
    public string $code;

    public function mount(string $code, ReportRegistry $registry): void
    {
        $this->authorize('reports.view');
        $this->code = $code;
        $report = $registry->get($code);
        $this->authorize($report->permission());
    }

    public function render(ReportRegistry $registry)
    {
        $exercise = Exercise::current();
        $report = $registry->get($this->code);
        $data = ['headers' => [], 'rows' => [], 'meta' => []];

        if ($exercise) {
            $data = $report->generate($exercise);
        }

        return view('livewire.reporting.preview', [
            'exercise' => $exercise,
            'report' => $report,
            'data' => $data,
        ]);
    }
}
