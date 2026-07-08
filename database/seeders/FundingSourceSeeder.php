<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Exercise;
use App\Models\FundingSource;
use Illuminate\Database\Seeder;

class FundingSourceSeeder extends Seeder
{
    public function run(): void
    {
        $exercise = Exercise::current();
        $xaf = Currency::query()->where('code', 'XAF')->first();
        $usd = Currency::query()->where('code', 'USD')->first();

        if (! $exercise || ! $xaf) {
            return;
        }

        $sources = [
            ['code' => 'RPRO', 'label' => 'Ressources propres CEEAC', 'type' => 'internal', 'amount' => 85450000000, 'currency' => $xaf->id],
            ['code' => 'CONT-EM', 'label' => 'Contributions des États membres', 'type' => 'internal', 'amount' => 54800000000, 'currency' => $xaf->id],
            ['code' => 'UE', 'label' => 'Fonds Union Européenne', 'type' => 'external', 'amount' => 12500000000, 'currency' => $xaf->id],
            ['code' => 'BAD', 'label' => 'Banque Africaine de Développement', 'type' => 'external', 'amount' => 8200000000, 'currency' => $xaf->id],
            ['code' => 'PRET-IDA', 'label' => 'IDA (Crédit)', 'type' => 'external', 'amount' => 0, 'currency' => $usd?->id ?? $xaf->id, 'status' => 'inactive'],
        ];

        foreach ($sources as $source) {
            FundingSource::query()->updateOrCreate(
                ['exercise_id' => $exercise->id, 'code' => $source['code']],
                [
                    'label' => $source['label'],
                    'type' => $source['type'],
                    'currency_id' => $source['currency'],
                    'planned_amount' => $source['amount'],
                    'status' => $source['status'] ?? 'active',
                ]
            );
        }
    }
}
