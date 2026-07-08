<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Services\Referentiel\NomenclatureImportService;
use Illuminate\Database\Seeder;

/**
 * Amorce la Nomenclature budgétaire par nature économique RÉELLE de la CEEAC
 * (annexe 1-a : recettes & dépenses par nature ; annexe 1-b : équilibre financier),
 * intégralement, en déléguant au service d'import (source de vérité unique, identique
 * à la commande `nomenclature:import` et au module d'importation).
 *
 * Données : database/data/nomenclature_ceeac.txt (Section → Titre → Article → Paragraphe
 * → Rubrique ; codes naturels conservés dans account_code, codes techniques préfixés par
 * le discriminant du Titre car les codes se répètent entre sections). Idempotent : la
 * version importée devient l'unique version active de l'exercice.
 */
class NomenclatureSeeder extends Seeder
{
    public function run(): void
    {
        $exercise = Exercise::current();
        if (! $exercise) {
            $this->command?->warn('NomenclatureSeeder ignoré : aucun exercice courant.');

            return;
        }

        $file = database_path('data/nomenclature_ceeac.txt');
        if (! is_file($file)) {
            $this->command?->warn("NomenclatureSeeder ignoré : fichier de données introuvable ({$file}).");

            return;
        }

        $r = app(NomenclatureImportService::class)->importFromFile($file, $exercise);

        $this->command?->info(
            "Nomenclature importée (version {$r['version_no']}) : {$r['total']} éléments — "
            ."{$r['titres']} titres, {$r['articles']} articles, {$r['paragraphes']} paragraphes, {$r['rubriques']} rubriques."
        );
    }
}
