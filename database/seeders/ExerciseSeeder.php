<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Models\FiscalPeriod;
use Illuminate\Database\Seeder;

class ExerciseSeeder extends Seeder
{
    public function run(): void
    {
        $exercise = Exercise::query()->updateOrCreate(
            ['fiscal_year' => 2026],
            [
                'code' => 'EXE-2026',
                'label' => 'Exercice budgétaire 2026',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'status' => 'open',
                'is_current' => true,
                'opened_at' => now(),
            ]
        );

        $periods = [
            ['code' => 'S1', 'label' => '1er semestre 2026', 'start' => '2026-01-01', 'end' => '2026-06-30'],
            ['code' => 'S2', 'label' => '2e semestre 2026', 'start' => '2026-07-01', 'end' => '2026-12-31'],
        ];

        foreach ($periods as $period) {
            FiscalPeriod::query()->updateOrCreate(
                ['exercise_id' => $exercise->id, 'code' => $period['code']],
                [
                    'label' => $period['label'],
                    'start_date' => $period['start'],
                    'end_date' => $period['end'],
                    'status' => 'open',
                ]
            );
        }
    }
}
