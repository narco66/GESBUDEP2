<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserAssignment;
use App\Services\Security\OrganizationScopeService;

class UserAssignmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([
            'assignments.manage', 'assignments.view', 'assignments.view-own',
            'assignments.view-service', 'assignments.view-direction',
        ]);
    }

    public function view(User $user, UserAssignment $assignment): bool
    {
        if ($user->can('assignments.manage') || $user->can('assignments.view')) {
            return true;
        }

        if ($user->can('assignments.view-own') && $assignment->user_id === $user->id) {
            return true;
        }

        $scope = app(OrganizationScopeService::class);
        $ids = $scope->directOrganizationUnitIdsFor($user);

        if ($user->can('assignments.view-service') && $ids !== null && in_array($assignment->organization_unit_id, $ids, true)) {
            return true;
        }

        $directionIds = $scope->directionOrganizationUnitIdsFor($user);

        return $user->can('assignments.view-direction')
            && $directionIds !== null
            && in_array($assignment->organization_unit_id, $directionIds, true);
    }

    public function create(User $user): bool
    {
        return $user->can('assignments.manage') || $user->can('assignments.create');
    }

    public function update(User $user, UserAssignment $assignment): bool
    {
        return ($user->can('assignments.manage') || $user->can('assignments.update'))
            && $this->view($user, $assignment);
    }

    public function end(User $user, UserAssignment $assignment): bool
    {
        return ($user->can('assignments.manage') || $user->can('assignments.end'))
            && $this->view($user, $assignment);
    }

    public function suspend(User $user, UserAssignment $assignment): bool
    {
        return ($user->can('assignments.manage') || $user->can('assignments.suspend'))
            && $this->view($user, $assignment);
    }

    public function reactivate(User $user, UserAssignment $assignment): bool
    {
        return ($user->can('assignments.manage') || $user->can('assignments.update'))
            && $this->view($user, $assignment);
    }

    public function setPrimary(User $user, UserAssignment $assignment): bool
    {
        return ($user->can('assignments.manage') || $user->can('assignments.set-primary'))
            && $this->view($user, $assignment);
    }

    public function export(User $user): bool
    {
        return $user->can('assignments.manage') || $user->can('assignments.export');
    }
}
