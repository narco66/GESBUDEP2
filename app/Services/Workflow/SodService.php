<?php

namespace App\Services\Workflow;

use App\Models\SodConflict;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class SodService
{
    /**
     * Séparation des fonctions PAR DOCUMENT (maker-checker) : l'acteur qui contrôle/valide
     * une opération ne peut pas être celui qui l'a initiée. Indépendant du cumul de rôles.
     * Ignore le contrôle si l'un des acteurs est inconnu (ex. amorçage sans authentification).
     */
    public function assertDistinctActor(?string $makerId, ?string $checkerId, string $stepLabel): void
    {
        if ($makerId !== null && $checkerId !== null && $makerId === $checkerId) {
            throw ValidationException::withMessages([
                'sod' => "Séparation des fonctions : l'initiateur d'une opération ne peut pas en assurer {$stepLabel}.",
            ]);
        }
    }

    public function assertCanPerform(User $user, string $permission): void
    {
        if (! $user->can($permission)) {
            throw ValidationException::withMessages(['permission' => 'Permission insuffisante.']);
        }

        $roleIds = $user->roles()->pluck('id')->all();
        if (count($roleIds) < 2) {
            return;
        }

        $conflicts = SodConflict::query()
            ->where('is_active', true)
            ->where(function ($q) use ($roleIds) {
                $q->whereIn('role_a_id', $roleIds)->whereIn('role_b_id', $roleIds);
            })
            ->get();

        foreach ($conflicts as $conflict) {
            $roleA = Role::findById($conflict->role_a_id);
            $roleB = Role::findById($conflict->role_b_id);

            if ($roleA && $roleB && $user->hasRole([$roleA->name, $roleB->name])) {
                $perms = $conflict->condition_json['permissions'] ?? [];
                if (empty($perms) || in_array($permission, $perms, true)) {
                    throw ValidationException::withMessages([
                        'sod' => "Conflit SoD : les rôles « {$roleA->name} » et « {$roleB->name} » ne peuvent pas être cumulés pour cette action.",
                    ]);
                }
            }
        }
    }
}
