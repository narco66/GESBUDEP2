<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Exercise;
use App\Models\PayerAccount;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Comptes payeurs de démonstration (trésorerie de la Commission) : un compte bancaire principal et une
 * caisse, en XAF, approvisionnés et plafonnés. Permet de dérouler la programmation et l'exécution des
 * paiements de bout en bout. Idempotent (updateOrCreate par référence). Valeurs indicatives.
 */
class PayerAccountSeeder extends Seeder
{
    public function run(): void
    {
        $exercise = Exercise::query()->where('status', 'open')->first();
        $currency = Currency::query()->where('code', 'XAF')->first();
        $admin = User::query()->where('username', 'nodoua')->first();
        $year = $exercise?->fiscal_year ?? date('Y');

        $accounts = [
            ['reference' => 'CPT-'.$year.'-0001', 'label' => 'Compte principal BEAC — CEEAC', 'account_type' => 'bank',
                'bank_name' => 'BEAC', 'account_number' => 'CEEAC-BEAC-0001', 'book_balance' => 5_000_000_000,
                'available_balance' => 5_000_000_000, 'ceiling_per_payment' => 2_000_000_000, 'is_default' => true],
            ['reference' => 'CPT-'.$year.'-0002', 'label' => 'Caisse menues dépenses', 'account_type' => 'cash',
                'bank_name' => null, 'account_number' => 'CAISSE-01', 'book_balance' => 20_000_000,
                'available_balance' => 20_000_000, 'ceiling_per_payment' => 2_000_000, 'is_default' => false],
        ];

        foreach ($accounts as $a) {
            PayerAccount::query()->updateOrCreate(
                ['reference' => $a['reference']],
                array_merge($a, [
                    'exercise_id' => $exercise?->id,
                    'currency_id' => $currency?->id,
                    'status' => 'active',
                    'created_by' => $admin?->id,
                ]),
            );
        }
    }
}
