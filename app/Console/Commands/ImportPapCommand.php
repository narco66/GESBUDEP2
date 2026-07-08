<?php

namespace App\Console\Commands;

use App\Services\Planification\PapImportService;
use Illuminate\Console\Command;

class ImportPapCommand extends Command
{
    protected $signature = 'pap:import {file : Chemin du fichier CSV du PAP}';

    protected $description = 'Importe un Plan Annuel de Performance (CSV hiérarchique) dans l\'exercice courant.';

    public function handle(PapImportService $service): int
    {
        $file = $this->argument('file');
        if (! is_file($file)) {
            $this->error("Fichier introuvable : $file");

            return self::FAILURE;
        }

        $this->info("Importation du PAP depuis : $file");
        $r = $service->importFromCsv($file);

        $this->table(
            ['Piliers', 'Axes', 'Produits', 'Activités', 'Total nœuds', 'Coût planifié (Budget 2026)'],
            [[$r['piliers'], $r['axes'], $r['produits'], $r['activites'], $r['total'], number_format($r['planned'], 0, ',', ' ')]]
        );
        $this->info("PAP importé (version {$r['version_no']}). Consultable sur /planification/pap.");

        return self::SUCCESS;
    }
}
