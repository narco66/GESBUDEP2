<?php

namespace Database\Seeders;

use App\Models\WithholdingRate;
use Illuminate\Database\Seeder;

/**
 * Référentiel de taux par défaut (taxes & retenues) pour la liquidation. Valeurs indicatives CEEAC,
 * à ajuster par l'administrateur fonctionnel. Idempotent (updateOrCreate par code + période).
 */
class WithholdingRateSeeder extends Seeder
{
    public function run(): void
    {
        $rates = [
            ['code' => 'TVA', 'label' => 'Taxe sur la valeur ajoutée', 'kind' => 'tax', 'rate' => 18, 'account_code' => '4434'],
            ['code' => 'RG', 'label' => 'Retenue de garantie', 'kind' => 'withholding', 'rate' => 5, 'account_code' => '4047'],
            ['code' => 'RF', 'label' => 'Retenue fiscale (à la source)', 'kind' => 'withholding', 'rate' => 5, 'account_code' => '4421'],
            ['code' => 'RS', 'label' => 'Retenue sociale', 'kind' => 'withholding', 'rate' => 3.5, 'account_code' => '4310'],
            ['code' => 'PEN', 'label' => 'Pénalité de retard (taux journalier)', 'kind' => 'penalty', 'rate' => 0.1, 'account_code' => '7581'],
        ];

        foreach ($rates as $rate) {
            WithholdingRate::query()->updateOrCreate(
                ['code' => $rate['code'], 'effective_from' => '2026-01-01'],
                array_merge($rate, ['effective_from' => '2026-01-01', 'is_active' => true]),
            );
        }
    }
}
