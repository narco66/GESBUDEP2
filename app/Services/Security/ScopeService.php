<?php

namespace App\Services\Security;

use App\Models\AssignmentScope;
use App\Models\RoleScope;
use App\Models\User;

/**
 * Résolution des PÉRIMÈTRES d'autorisation NON hiérarchiques d'un utilisateur (Lot 3, §26). Combine les
 * périmètres par défaut de ses rôles (`role_scopes`) et ceux de ses affectations actives
 * (`assignment_scopes`). Un type de périmètre sans aucune valeur = AUCUNE restriction (accès total sur
 * cette dimension). Le périmètre organisationnel descendant reste géré par OrganizationScopeService.
 */
class ScopeService
{
    /**
     * Valeurs autorisées d'un type de périmètre pour un utilisateur.
     *
     * @return array<int, string>|null null = pas de restriction sur ce type
     */
    public function valuesFor(User $user, string $scopeType): ?array
    {
        $roleIds = $user->roles()->pluck('id');

        $roleScopes = RoleScope::query()
            ->whereIn('role_id', $roleIds)
            ->where('scope_type', $scopeType)
            ->pluck('scope_value');

        $assignmentScopes = AssignmentScope::query()
            ->where('scope_type', $scopeType)
            ->whereHas('assignment', fn ($q) => $q->where('user_id', $user->id)->where('status', 'active'))
            ->pluck('scope_value');

        $merged = $roleScopes->merge($assignmentScopes)->unique()->values();

        return $merged->isEmpty() ? null : $merged->all();
    }

    /** Le périmètre autorise-t-il cette valeur ? (null/absent = autorisé). */
    public function allows(User $user, string $scopeType, ?string $value): bool
    {
        if ($value === null) {
            return true;
        }

        $values = $this->valuesFor($user, $scopeType);

        return $values === null || in_array($value, $values, true);
    }
}
