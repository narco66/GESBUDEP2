<?php

namespace Database\Seeders;

use App\Models\RoleProfile;
use App\Services\Security\RolePermissionTemplateService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Rôles institutionnels CEEAC — Lot 1. Cadrage : SUPERPOSER les 16 rôles hiérarchiques au modèle
 * fonctionnel existant. Chaque rôle CEEAC est créé comme un BUNDLE de permissions du catalogue existant
 * (needs, commitments, payments…) + quelques permissions institutionnelles (approbation/signature/
 * délégation exécutives). Les 12 rôles fonctionnels ne sont PAS modifiés (le rôle CEEAC « comptable » est
 * nommé `comptable-ceeac` pour ne pas écraser le rôle fonctionnel `comptable`). Les métadonnées
 * institutionnelles vont dans `role_profiles` (catégorie, grade, filière, rôles d'origine mappés).
 * Idempotent.
 */
class CeeacRolesSeeder extends Seeder
{
    /** Permissions institutionnelles ajoutées (au-delà du catalogue fonctionnel). */
    private const INSTITUTIONAL_PERMISSIONS = ['institutional.approve', 'institutional.sign', 'delegations.grant'];

    public function run(): void
    {
        foreach (self::INSTITUTIONAL_PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        foreach (app(RolePermissionTemplateService::class)->ceeacDefinitions() as $def) {
            $role = Role::firstOrCreate(['name' => $def['role'], 'guard_name' => 'web']);
            $role->syncPermissions($def['permissions']);

            RoleProfile::query()->updateOrCreate(
                ['code' => $def['code']],
                [
                    'role_id' => $role->id,
                    'category' => $def['category'],
                    'grade_level' => $def['grade'],
                    'is_institutional' => true,
                    'org_unit_type' => $def['org_unit_type'] ?? null,
                    'default_org_code' => $def['default_org'] ?? null,
                    'description' => $def['description'],
                    'mapped_from' => $def['mapped_from'] ?? [],
                    'is_active' => true,
                ],
            );
        }
    }
}
