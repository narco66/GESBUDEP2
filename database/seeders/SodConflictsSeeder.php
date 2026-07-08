<?php

namespace Database\Seeders;

use App\Models\SodConflict;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class SodConflictsSeeder extends Seeder
{
    public function run(): void
    {
        $roles = Role::query()->pluck('id', 'name');

        $pairs = [
            ['initiateur', 'controleur_financier', ['needs.validate', 'commitments.validate']],
            ['gestionnaire_credits', 'comptable', ['commitments.validate', 'payments.reconcile']],
            ['ordonnateur', 'comptable', ['payment_orders.validate', 'payments.create']],
        ];

        foreach ($pairs as [$roleA, $roleB, $permissions]) {
            $aId = $roles[$roleA] ?? null;
            $bId = $roles[$roleB] ?? null;
            if (! $aId || ! $bId) {
                continue;
            }

            SodConflict::query()->updateOrCreate(
                ['role_a_id' => min($aId, $bId), 'role_b_id' => max($aId, $bId)],
                [
                    'conflict_level' => 'absolute',
                    'condition_json' => ['permissions' => $permissions],
                    'is_active' => true,
                ]
            );
        }
    }
}
