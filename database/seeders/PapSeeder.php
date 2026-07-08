<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Services\Planification\PapImportService;
use Illuminate\Database\Seeder;

/**
 * Amorce le Plan Annuel de Performance RÉEL 2026 de la CEEAC, intégralement, en déléguant
 * au service d'import (source de vérité unique, identique à `pap:import` et au module
 * d'importation).
 *
 * Données : database/data/pap_2026.csv — 6 piliers (201-206) → axes → produits → activités,
 * montants en milliers convertis en FCFA ; total 22 365 281 000 FCFA (le chapitre 209
 * « assises statutaires » n'appartient pas au PAP : il relève du budget par nature hors PAP).
 * Idempotent : une version RBM/PAP dédiée (n° 2026) est reconstruite et activée.
 */
class PapSeeder extends Seeder
{
    public function run(): void
    {
        $exercise = Exercise::current();
        if (! $exercise) {
            $this->command?->warn('PapSeeder ignoré : aucun exercice courant.');

            return;
        }

        $csv = database_path('data/pap_2026.csv');
        if (! is_file($csv)) {
            $this->command?->warn("PapSeeder ignoré : fichier de données introuvable ({$csv}).");

            return;
        }

        $r = app(PapImportService::class)->importFromCsv($csv, $exercise);

        $this->command?->info(
            "PAP importé (version {$r['version_no']}) : {$r['total']} éléments — "
            ."{$r['piliers']} piliers, {$r['axes']} axes, {$r['produits']} produits, {$r['activites']} activités — "
            .'planifié '.number_format($r['planned'], 0, ',', ' ').' FCFA.'
        );
    }
}
