<?php

namespace App\Console\Commands;

use App\Services\Referentiel\NomenclatureImportService;
use Illuminate\Console\Command;

class ImportNomenclatureCommand extends Command
{
    protected $signature = 'nomenclature:import {file : Chemin du fichier de nomenclature (txt/csv)}';

    protected $description = 'Importe la Nomenclature budgétaire par nature économique dans l\'exercice courant.';

    public function handle(NomenclatureImportService $service): int
    {
        $file = $this->argument('file');
        if (! is_file($file)) {
            $this->error("Fichier introuvable : $file");

            return self::FAILURE;
        }

        $this->info("Importation de la nomenclature depuis : $file");
        $r = $service->importFromFile($file);

        $this->table(
            ['Titres', 'Articles', 'Paragraphes', 'Rubriques', 'Total'],
            [[$r['titres'], $r['articles'], $r['paragraphes'], $r['rubriques'], $r['total']]]
        );
        $this->info("Nomenclature importée (version {$r['version_no']}, active). Consultable sur /referentiels/nomenclature.");

        return self::SUCCESS;
    }
}
