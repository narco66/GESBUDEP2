<?php

namespace App\Console\Commands;

use App\Services\Budget\BudgetImportService;
use Illuminate\Console\Command;

class ImportBudgetCommand extends Command
{
    protected $signature = 'budget:import {file : Chemin du fichier CSV du budget}';

    protected $description = 'Importe le Budget (dépenses par nature) dans l\'exercice courant.';

    public function handle(BudgetImportService $service): int
    {
        $file = $this->argument('file');
        if (! is_file($file)) {
            $this->error("Fichier introuvable : $file");

            return self::FAILURE;
        }

        $this->info("Importation du budget depuis : $file");
        $r = $service->importFromCsv($file);

        $this->table(
            ['Lignes budgétaires', 'Montant total (Budget 2026)'],
            [[$r['lines'], number_format($r['total'], 0, ',', ' ')]]
        );
        $this->info("Budget importé (version {$r['version_no']}). Consultable sur /budget/lignes.");

        return self::SUCCESS;
    }
}
