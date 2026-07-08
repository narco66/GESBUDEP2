<?php

namespace App\Console\Commands;

use App\Models\ReportSchedule;
use App\Reports\ReportRegistry;
use Illuminate\Console\Command;

class RunReportSchedules extends Command
{
    protected $signature = 'reports:run-schedules';

    protected $description = 'Exécute les rapports planifiés dont la date est échue';

    public function handle(ReportRegistry $registry): int
    {
        $schedules = ReportSchedule::query()
            ->where('is_active', true)
            ->where('next_run_at', '<=', now())
            ->with('exercise')
            ->get();

        foreach ($schedules as $schedule) {
            if (! $schedule->exercise) {
                continue;
            }

            try {
                $registry->run($schedule->report_code, $schedule->exercise, $schedule->format);
            } catch (\Throwable $e) {
                $this->error("Erreur {$schedule->report_code}: {$e->getMessage()}");
                continue;
            }

            $schedule->update([
                'next_run_at' => match ($schedule->frequency) {
                    'weekly' => now()->addWeek(),
                    'quarterly' => now()->addMonths(3),
                    default => now()->addMonth(),
                },
            ]);

            $this->info("Rapport {$schedule->report_code} exécuté pour exercice {$schedule->exercise->fiscal_year}.");
        }

        return self::SUCCESS;
    }
}
