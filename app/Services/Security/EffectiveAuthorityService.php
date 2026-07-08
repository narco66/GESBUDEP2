<?php

namespace App\Services\Security;

use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Résout l'AUTORITÉ EFFECTIVE d'une personne à une date (Lot 5) en combinant trois sources :
 *  1. ses permissions propres (rôles Spatie détenus) ;
 *  2. les permissions reçues par DÉLÉGATION active ;
 *  3. les permissions des rôles conférés par INTÉRIM / SUPPLÉANCE active.
 * Ce service est consultable par le moteur de décision (Lot 7) ; il ne modifie jamais les rôles Spatie de
 * la personne (l'autorité temporaire reste bornée dans le temps et traçable).
 */
class EffectiveAuthorityService
{
    public function __construct(
        private readonly DelegationService $delegations,
        private readonly ActingAssignmentService $acting,
    ) {}

    /** La personne détient-elle cette permission, en propre OU par délégation/intérim, à cette date ? */
    public function can(User $user, string $permission, ?string $day = null): bool
    {
        if ($user->can($permission)) {
            return true;
        }

        if ($this->delegations->hasDelegatedPermission($user, $permission, $day)) {
            return true;
        }

        return in_array($permission, $this->actingPermissions($user, $day), true);
    }

    /**
     * Ensemble des permissions effectives de la personne à cette date.
     *
     * @return array<int, string>
     */
    public function effectivePermissions(User $user, ?string $day = null): array
    {
        $own = $user->getAllPermissions()->pluck('name')->all();
        $delegated = $this->delegations->delegatedPermissions($user, $day);
        $acting = $this->actingPermissions($user, $day);

        return array_values(array_unique(array_merge($own, $delegated, $acting)));
    }

    /**
     * Rôles effectifs de la personne : rôles propres + rôles conférés par intérim/suppléance active.
     *
     * @return array<int, string>
     */
    public function effectiveRoles(User $user, ?string $day = null): array
    {
        return array_values(array_unique(array_merge(
            $user->getRoleNames()->all(),
            $this->acting->effectiveRolesFor($user, $day),
        )));
    }

    /**
     * Permissions conférées par les rôles d'intérim/suppléance actifs.
     *
     * @return array<int, string>
     */
    private function actingPermissions(User $user, ?string $day = null): array
    {
        $roleNames = $this->acting->effectiveRolesFor($user, $day);
        if ($roleNames === []) {
            return [];
        }

        return Role::query()
            ->whereIn('name', $roleNames)
            ->with('permissions:id,name')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->unique()
            ->values()
            ->all();
    }
}
