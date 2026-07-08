<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Exercise;
use App\Services\Budget\BudgetImportService;
use App\Services\Budget\PapBudgetLinkService;
use Illuminate\Database\Seeder;

/**
 * Amorce le Budget 2026 RÉEL de la Commission de la CEEAC (annexe n° 2 — dépenses par
 * nature), intégralement, en déléguant au service d'import (source de vérité unique,
 * identique à la commande `budget:import` et au module d'importation).
 *
 * Données : database/data/budget_2026.csv (toutes les lignes-feuilles de l'annexe,
 * y compris à crédit nul ; total 17 940 514 803 FCFA). Idempotent.
 *
 * Le rattachement au PAP (budget consolidé hors PAP + PAP) est ensuite matérialisé si un
 * Plan Annuel de Performance réel est disponible pour l'exercice ; sans quoi il est ignoré
 * sans erreur (les liaisons économiques et PAP dépendent des référentiels réels importés).
 */
class BudgetSeeder extends Seeder
{
    public function run(): void
    {
        $exercise = Exercise::current();
        $currency = Currency::query()->where('code', 'XAF')->first() ?? Currency::query()->first();

        if (! $exercise || ! $currency) {
            $this->command?->warn('BudgetSeeder ignoré : exercice courant ou devise absente.');

            return;
        }

        $csv = database_path('data/budget_2026.csv');
        if (! is_file($csv)) {
            $this->command?->warn("BudgetSeeder ignoré : fichier de données introuvable ({$csv}).");

            return;
        }

        // 1. Budget par nature (hors PAP) — import intégral et idempotent.
        $result = app(BudgetImportService::class)->importFromCsv($csv, $exercise);
        $this->command?->info(
            "Budget 2026 importé (version {$result['version_no']}) : {$result['lines']} lignes — "
            .number_format($result['total'], 0, ',', ' ').' FCFA.'
        );

        // 2. Budget rattaché au PAP — matérialisé si un PAP réel existe (sinon ignoré).
        try {
            $pap = app(PapBudgetLinkService::class)->link($exercise);
            if (($pap['lines'] ?? 0) > 0) {
                $this->command?->info(
                    "Budget PAP rattaché : {$pap['lines']} lignes — "
                    .number_format($pap['total'] ?? 0, 0, ',', ' ').' FCFA.'
                );
            }
        } catch (\Throwable $e) {
            $this->command?->warn('Rattachement PAP ignoré : '.$e->getMessage());
        }
    }
}
