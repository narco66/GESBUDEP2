<?php

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        $currencies = [
            ['code' => 'XAF', 'label' => 'Franc CFA (CEMAC)', 'minor_units' => 0],
            ['code' => 'EUR', 'label' => 'Euro', 'minor_units' => 2],
            ['code' => 'USD', 'label' => 'Dollar américain', 'minor_units' => 2],
        ];

        foreach ($currencies as $currency) {
            Currency::query()->updateOrCreate(
                ['code' => $currency['code']],
                array_merge($currency, ['is_active' => true])
            );
        }
    }
}
