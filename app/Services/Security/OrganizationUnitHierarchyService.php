<?php

namespace App\Services\Security;

use App\Models\OrganizationUnit;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Filtrage hiérarchique département → structure intermédiaire → unité pour les écrans d'affectation.
 *
 * Au sein du référentiel CEEAC, le niveau intermédiaire regroupe directions, cabinets,
 * structures rattachées (agence comptable, contrôle financier, bureaux de liaison…).
 */
class OrganizationUnitHierarchyService
{
    /** @var list<string> */
    private const DEPARTMENT_TYPES = ['dept_institutionnel', 'dept_appui', 'dept_technique'];

    /** @var list<string> */
    private const SERVICE_TYPES = ['service', 'composante'];

    /** @param  Collection<int, OrganizationUnit>  $units */
    public function departments(Collection $units): Collection
    {
        return $units->filter(fn (OrganizationUnit $u) => in_array($u->type?->code, self::DEPARTMENT_TYPES, true))
            ->sortBy('code')
            ->values();
    }

    /**
     * Structures de premier niveau sous un département (directions, cabinets, structures rattachées…).
     *
     * @param  Collection<int, OrganizationUnit>  $units
     */
    public function intermediatesForDepartment(Collection $units, ?string $departmentId): Collection
    {
        if (! $departmentId) {
            return collect();
        }

        return $units->filter(fn (OrganizationUnit $u) => $u->parent_id === $departmentId)
            ->sortBy('code')
            ->values();
    }

    /** @deprecated Utiliser intermediatesForDepartment() */
    public function directionsForDepartment(Collection $units, ?string $departmentId): Collection
    {
        return $this->intermediatesForDepartment($units, $departmentId);
    }

    /**
     * Unités filles directes d'une structure intermédiaire (services, directions internes, bureaux…).
     *
     * @param  Collection<int, OrganizationUnit>  $units
     */
    public function childrenForIntermediate(Collection $units, ?string $intermediateId): Collection
    {
        if (! $intermediateId) {
            return collect();
        }

        return $units->filter(fn (OrganizationUnit $u) => $u->parent_id === $intermediateId)
            ->sortBy('code')
            ->values();
    }

    /** @deprecated Utiliser childrenForIntermediate() */
    public function servicesForDirection(Collection $units, ?string $directionId): Collection
    {
        return $this->childrenForIntermediate($units, $directionId);
    }

    public function resolveTargetUnitId(?string $serviceId, ?string $directionId, ?string $departmentId): ?string
    {
        return $serviceId ?: $directionId ?: $departmentId;
    }

    /**
     * @throws ValidationException
     */
    public function assertHierarchyConsistency(
        ?string $departmentId,
        ?string $directionId,
        ?string $serviceId,
        string $organizationUnitId,
    ): void {
        $unit = OrganizationUnit::query()->with('type')->findOrFail($organizationUnitId);

        if ($serviceId && $serviceId !== $organizationUnitId) {
            throw ValidationException::withMessages([
                'service_id' => 'L\'unité sélectionnée ne correspond pas à la structure cible.',
            ]);
        }

        if ($directionId) {
            $intermediate = OrganizationUnit::query()->find($directionId);
            if (! $intermediate) {
                throw ValidationException::withMessages(['direction_id' => 'Structure intermédiaire invalide.']);
            }

            if ($departmentId && $intermediate->parent_id !== $departmentId && ! $this->isUnder($intermediate, $departmentId)) {
                throw ValidationException::withMessages([
                    'direction_id' => 'Cette structure n\'appartient pas au département sélectionné.',
                ]);
            }

            if ($serviceId) {
                $child = OrganizationUnit::query()->find($serviceId);
                if (! $child || $child->parent_id !== $directionId) {
                    throw ValidationException::withMessages([
                        'service_id' => 'Cette unité n\'appartient pas à la structure intermédiaire sélectionnée.',
                    ]);
                }
            } elseif ($unit->id !== $directionId && $unit->parent_id !== $directionId) {
                if (! $this->isUnder($unit, $directionId)) {
                    throw ValidationException::withMessages([
                        'direction_id' => 'La structure cible ne correspond pas à la sélection.',
                    ]);
                }
            }
        }

        if ($departmentId && ! $this->isUnder($unit, $departmentId) && $unit->id !== $departmentId) {
            throw ValidationException::withMessages([
                'department_id' => 'La structure cible n\'appartient pas au département sélectionné.',
            ]);
        }
    }

    /** @return list<OrganizationUnit> */
    public function breadcrumb(OrganizationUnit $unit): array
    {
        $chain = [];
        $current = $unit->loadMissing('type');
        $visited = [];

        while ($current && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            $chain[] = $current;
            if (! $current->parent_id) {
                break;
            }
            $current = OrganizationUnit::query()->with('type')->find($current->parent_id);
        }

        return array_reverse($chain);
    }

    public function departmentFromBreadcrumb(array $breadcrumb): ?OrganizationUnit
    {
        foreach ($breadcrumb as $unit) {
            if (in_array($unit->type?->code, self::DEPARTMENT_TYPES, true)) {
                return $unit;
            }
        }

        return null;
    }

    /** Structure intermédiaire : enfant direct du département sur le chemin vers l'unité cible. */
    public function intermediateFromBreadcrumb(array $breadcrumb): ?OrganizationUnit
    {
        $department = $this->departmentFromBreadcrumb($breadcrumb);
        if (! $department) {
            return null;
        }

        $afterDepartment = false;
        foreach ($breadcrumb as $unit) {
            if ($afterDepartment) {
                return $unit;
            }
            if ($unit->id === $department->id) {
                $afterDepartment = true;
            }
        }

        return null;
    }

    /** @deprecated Utiliser intermediateFromBreadcrumb() */
    public function directionFromBreadcrumb(array $breadcrumb): ?OrganizationUnit
    {
        return $this->intermediateFromBreadcrumb($breadcrumb);
    }

    /** Unité fille sélectionnée (niveau 3) ou null si l'affectation porte sur la structure intermédiaire. */
    public function childFromBreadcrumb(array $breadcrumb): ?OrganizationUnit
    {
        if ($breadcrumb === []) {
            return null;
        }

        $target = $breadcrumb[array_key_last($breadcrumb)];
        $intermediate = $this->intermediateFromBreadcrumb($breadcrumb);

        if (! $intermediate || $target->id === $intermediate->id) {
            return null;
        }

        if ($target->parent_id === $intermediate->id) {
            return $target;
        }

        foreach ($breadcrumb as $unit) {
            if ($unit->parent_id === $intermediate->id && ($target->id === $unit->id || $this->isUnder($target, $unit->id))) {
                return $unit;
            }
        }

        return null;
    }

    public function serviceFromBreadcrumb(array $breadcrumb): ?OrganizationUnit
    {
        $child = $this->childFromBreadcrumb($breadcrumb);
        if ($child && in_array($child->type?->code, self::SERVICE_TYPES, true)) {
            return $child;
        }

        foreach ($breadcrumb as $unit) {
            if (in_array($unit->type?->code, self::SERVICE_TYPES, true)) {
                return $unit;
            }
        }

        return $child;
    }

    private function isUnder(OrganizationUnit $unit, string $ancestorId): bool
    {
        $current = $unit;
        $visited = [];

        while ($current && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            if ($current->id === $ancestorId) {
                return true;
            }
            if (! $current->parent_id) {
                break;
            }
            $current = OrganizationUnit::query()->find($current->parent_id);
        }

        return false;
    }
}
