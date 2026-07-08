<?php

namespace Database\Seeders;

use App\Models\BankSignatory;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Signataires bancaires de démonstration : l'Agent comptable est habilité à signer sur tous les comptes
 * payeurs, avec un plafond élevé et sans co-signature obligatoire. Permet de dérouler la signature et la
 * transmission des lots de bout en bout. Idempotent (updateOrCreate par référence).
 */
class BankSignatorySeeder extends Seeder
{
    public function run(): void
    {
        $comptable = User::query()->where('username', 'comptable')->first();
        if (! $comptable) {
            return;
        }

        $year = Exercise::query()->where('status', 'open')->value('fiscal_year') ?? date('Y');
        $currency = Currency::query()->where('code', 'XAF')->first();

        BankSignatory::query()->updateOrCreate(
            ['reference' => 'SIGB-'.$year.'-0001'],
            [
                'user_id' => $comptable->id,
                'payer_account_id' => null,          // tous les comptes
                'ceiling' => 3_000_000_000,
                'currency_id' => $currency?->id,
                'valid_from' => $year.'-01-01',
                'valid_until' => null,
                'requires_cosign' => false,
                'status' => 'active',
                'created_by' => $comptable->id,
            ],
        );
    }
}
