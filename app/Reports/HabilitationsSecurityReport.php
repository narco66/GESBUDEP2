<?php

namespace App\Reports;

use App\Enums\RoleCategory;
use App\Models\ApprovalLimit;
use App\Models\AuthorizationLog;
use App\Models\Delegation;
use App\Models\Exercise;
use App\Models\RoleIncompatibility;
use App\Models\RoleProfile;
use App\Reports\Contracts\ReportInterface;

/**
 * État de synthèse des HABILITATIONS & de la SÉCURITÉ (RPT-HAB-01, Lot 9). Consolide, par rôle
 * hiérarchique CEEAC : la filière, le grade, le nombre de titulaires, le nombre de permissions, le
 * plafond d'engagement et le nombre d'incompatibilités de filière. La métadonnée agrège les compteurs
 * transverses (délégations actives, plafonds configurés, incompatibilités, accès refusés sur 30 jours).
 * Référentiel de sécurité global (indépendant de l'exercice).
 */
class HabilitationsSecurityReport implements ReportInterface
{
    public function code(): string
    {
        return 'RPT-HAB-01';
    }

    public function title(): string
    {
        return 'Habilitations & sécurité';
    }

    public function description(): string
    {
        return 'Annuaire des rôles CEEAC : filière, grade, titulaires, permissions, plafond d\'engagement et incompatibilités.';
    }

    public function category(): string
    {
        return 'audit';
    }

    public function permission(): string
    {
        return 'roles.manage';
    }

    public function generate(Exercise $exercise): array
    {
        $profiles = RoleProfile::query()->with('role.permissions')->orderBy('category')->orderBy('grade_level')->get();

        // Nombre d'incompatibilités par filière (matrice §29).
        $incompatByCategory = [];
        foreach (RoleIncompatibility::query()->where('kind', 'category')->where('is_active', true)->get() as $inc) {
            $incompatByCategory[$inc->ref_a] = ($incompatByCategory[$inc->ref_a] ?? 0) + 1;
            $incompatByCategory[$inc->ref_b] = ($incompatByCategory[$inc->ref_b] ?? 0) + 1;
        }

        // Plafond d'engagement par rôle.
        $ceilings = ApprovalLimit::query()
            ->where('is_active', true)->where('subject_kind', 'role')->where('operation', 'commitment')
            ->get()->keyBy('subject_ref');

        $rows = [];
        $totalTitulaires = 0;
        $totalPermissions = 0;
        foreach ($profiles as $profile) {
            $roleName = $profile->role?->name ?? $profile->code;
            $titulaires = $profile->role?->users()->count() ?? 0;
            $permissions = $profile->role?->permissions->count() ?? 0;
            $totalTitulaires += $titulaires;
            $totalPermissions += $permissions;

            $ceiling = $ceilings->get($roleName);
            $ceilingLabel = $ceiling === null
                ? '—'
                : ($ceiling->max_amount === null ? 'Illimité' : number_format((float) $ceiling->max_amount, 0, ',', ' '));

            $rows[] = [
                $roleName,
                RoleCategory::tryFrom((string) $profile->category)?->label() ?? $profile->category,
                $profile->grade_level,
                $titulaires,
                $permissions,
                $ceilingLabel,
                $incompatByCategory[$profile->category] ?? 0,
            ];
        }

        $rows[] = ['TOTAL', '', '', $totalTitulaires, $totalPermissions, '', ''];

        $deniedRecently = AuthorizationLog::query()
            ->where('decision', 'denied')
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        return [
            'headers' => ['Rôle', 'Filière', 'Grade', 'Titulaires', 'Permissions', 'Plafond engagement', 'Incompat.'],
            'rows' => $rows,
            'meta' => [
                'Exercice' => $exercise->fiscal_year,
                'Rôles hiérarchiques' => $profiles->count(),
                'Délégations actives' => Delegation::query()->activeOn(now()->toDateString())->count(),
                'Plafonds configurés' => ApprovalLimit::query()->where('is_active', true)->count(),
                'Incompatibilités' => RoleIncompatibility::query()->where('is_active', true)->count(),
                'Accès refusés (30 j)' => $deniedRecently,
            ],
        ];
    }
}
