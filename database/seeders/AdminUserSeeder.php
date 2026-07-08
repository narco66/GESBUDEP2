<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->updateOrCreate(
            ['email' => 'narcisse.odoua@ceeac.int'],
            [
                'username' => 'nodoua',
                'display_name' => 'Narcisse ODOUA',
                'password' => Hash::make('GESBUDEP2026!'),
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $admin->assignRole('administrateur');

        // Second acteur habilité, requis par la séparation des fonctions par document
        // (l'initiateur d'une opération ne peut pas en assurer le contrôle/visa).
        $controller = User::query()->updateOrCreate(
            ['email' => 'controle.financier@ceeac.int'],
            [
                'username' => 'cfinancier',
                'display_name' => 'Contrôle Financier Central',
                'password' => Hash::make('GESBUDEP2026!'),
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $controller->assignRole('administrateur');
    }
}
