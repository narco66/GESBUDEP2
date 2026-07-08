<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Security\PositionAssignmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Comptes opérationnels CEEAC (DSI) — affectations poste + structure requises pour le périmètre
 * organisationnel (validation des besoins par le chef de service). Idempotent.
 */
class CeeacOperationalUsersSeeder extends Seeder
{
    private const PASSWORD = 'GESBUDEP2026!';

    /** @var array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}> */
    private const USERS = [
        ['s.mba', 'Stevy MBA', 'stevy.mba@ceeac-eccas.org', 'expert', 'PST-EXPERT', 'DSG-DSI-SED'],
        ['n.odoua', 'Narcisse ODOUA', 'narcisse.odoua@ceeac-eccas.org', 'chef-de-service', 'PST-CHEF-SERVICE', 'DSG-DSI-SED'],
        ['d.dsi', 'Directeur DSI', 'directeur.dsi@ceeac-eccas.org', 'directeur', 'PST-DIRECTEUR', 'DSG-DSI'],
    ];

    public function run(): void
    {
        $assigner = app(PositionAssignmentService::class);

        foreach (self::USERS as [$username, $name, $email, $role, $positionCode, $orgCode]) {
            $user = User::query()->updateOrCreate(
                ['email' => $email],
                [
                    'username' => $username,
                    'display_name' => $name,
                    'password' => Hash::make(self::PASSWORD),
                    'status' => 'active',
                    'email_verified_at' => now(),
                ],
            );

            if (! $user->hasRole($role)) {
                $user->assignRole($role);
            }

            $hasActiveOnOrg = $user->assignments()
                ->where('status', 'active')
                ->whereHas('organizationUnit', fn ($q) => $q->where('code', $orgCode))
                ->exists();

            if (! $hasActiveOnOrg) {
                $assigner->assign($user, $positionCode, $orgCode);
            }
        }
    }
}
