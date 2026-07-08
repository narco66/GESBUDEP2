<?php

namespace App\Livewire\Administration;

use App\Enums\UserAssignmentStatus;
use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\OrganizationVersion;
use App\Models\Position;
use App\Models\User;
use App\Models\UserAssignment;
use App\Services\Security\OrganizationUnitHierarchyService;
use App\Services\Security\UserAssignmentService;
use App\Support\Traits\InteractsWithModalFeedback;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Affectations organisationnelles — GESBUDEP')]
class UserAssignmentsIndex extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $primaryFilter = '';

    public ?string $filterUserId = null;

    public ?string $filterDepartmentId = null;

    public ?string $filterDirectionId = null;

    public ?string $filterServiceId = null;

    public ?string $filterPositionId = null;

    public bool $showModal = false;

    public bool $showEndModal = false;

    public ?string $editingId = null;

    public ?string $endTargetId = null;

    public string $endReason = '';

    public ?string $user_id = null;

    public ?string $department_id = null;

    public ?string $direction_id = null;

    public ?string $service_id = null;

    public ?string $position_id = null;

    public ?string $supervisor_id = null;

    public string $start_date = '';

    public ?string $end_date = null;

    public bool $is_primary = true;

    public string $reason = '';

    public string $observations = '';

    public function mount(): void
    {
        $this->authorize('viewAny', UserAssignment::class);
        $this->start_date = now()->toDateString();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPrimaryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDepartmentId(): void
    {
        $this->filterDirectionId = null;
        $this->filterServiceId = null;
        $this->resetPage();
    }

    public function updatedFilterDirectionId(): void
    {
        $this->filterServiceId = null;
        $this->resetPage();
    }

    public function updatedDepartmentId(): void
    {
        $this->direction_id = null;
        $this->service_id = null;
    }

    public function updatedDirectionId(): void
    {
        $this->service_id = null;
    }

    public function openCreate(): void
    {
        $this->authorize('create', UserAssignment::class);
        $this->clearModalFeedback();
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(string $id): void
    {
        $assignment = UserAssignment::query()->with('organizationUnit.type')->findOrFail($id);
        $this->authorize('update', $assignment);
        $this->clearModalFeedback();

        $hierarchy = app(OrganizationUnitHierarchyService::class);
        $crumb = $assignment->organizationUnit
            ? $hierarchy->breadcrumb($assignment->organizationUnit)
            : [];

        $this->editingId = $assignment->id;
        $this->user_id = $assignment->user_id;
        $this->department_id = $hierarchy->departmentFromBreadcrumb($crumb)?->id;
        $this->direction_id = $hierarchy->intermediateFromBreadcrumb($crumb)?->id;
        $this->service_id = $hierarchy->childFromBreadcrumb($crumb)?->id;
        $this->position_id = $assignment->position_id;
        $this->supervisor_id = $assignment->supervisor_id;
        $this->start_date = $assignment->start_date?->format('Y-m-d') ?? now()->toDateString();
        $this->end_date = $assignment->end_date?->format('Y-m-d');
        $this->is_primary = $assignment->is_primary;
        $this->reason = $assignment->reason ?? '';
        $this->observations = $assignment->observations ?? '';
        $this->showModal = true;
    }

    public function save(UserAssignmentService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->validate([
                'user_id' => 'required|uuid|exists:users,id',
                'start_date' => 'required|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'department_id' => 'nullable|uuid|exists:organization_units,id',
                'direction_id' => 'nullable|uuid|exists:organization_units,id',
                'service_id' => 'nullable|uuid|exists:organization_units,id',
                'position_id' => 'nullable|uuid|exists:positions,id',
                'supervisor_id' => 'nullable|uuid|exists:users,id',
                'reason' => 'nullable|string|max:1000',
                'observations' => 'nullable|string|max:2000',
            ], [], [
                'user_id' => 'utilisateur',
                'start_date' => 'date de début',
                'end_date' => 'date de fin',
            ]);

            if (! $this->department_id && ! $this->direction_id && ! $this->service_id) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'department_id' => 'Sélectionnez au minimum une structure organisationnelle.',
                ]);
            }

            $payload = [
                'user_id' => $this->user_id,
                'department_id' => $this->department_id,
                'direction_id' => $this->direction_id,
                'service_id' => $this->service_id,
                'position_id' => $this->position_id ?: null,
                'supervisor_id' => $this->supervisor_id ?: null,
                'start_date' => $this->start_date,
                'end_date' => $this->end_date ?: null,
                'is_primary' => $this->is_primary,
                'reason' => $this->reason ?: null,
                'observations' => $this->observations ?: null,
            ];

            if ($this->editingId) {
                $assignment = UserAssignment::query()->findOrFail($this->editingId);
                $this->authorize('update', $assignment);
                $service->update($assignment, $payload);
            } else {
                $this->authorize('create', UserAssignment::class);
                $service->create($payload);
            }
        }, $this->editingId ? 'Modification enregistrée avec succès.' : 'Affectation enregistrée avec succès.', 'showModal', function () {
            $this->resetForm();
        });
    }

    public function openEnd(string $id): void
    {
        $assignment = UserAssignment::query()->findOrFail($id);
        $this->authorize('end', $assignment);
        $this->clearModalFeedback();
        $this->endTargetId = $id;
        $this->endReason = '';
        $this->showEndModal = true;
    }

    public function confirmEnd(UserAssignmentService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->validate(['endReason' => 'required|string|min:3|max:500']);
            $assignment = UserAssignment::query()->findOrFail($this->endTargetId);
            $this->authorize('end', $assignment);
            $service->end($assignment, $this->endReason);
        }, 'Affectation clôturée avec succès.', 'showEndModal', function () {
            $this->reset(['endTargetId', 'endReason']);
        });
    }

    public function suspend(string $id, UserAssignmentService $service): void
    {
        $assignment = UserAssignment::query()->findOrFail($id);
        $this->authorize('suspend', $assignment);
        $service->suspend($assignment, 'Suspension administrative.');
        session()->flash('success', 'Affectation suspendue.');
    }

    public function reactivate(string $id, UserAssignmentService $service): void
    {
        $assignment = UserAssignment::query()->findOrFail($id);
        $this->authorize('reactivate', $assignment);
        $service->reactivate($assignment, 'Réactivation.');
        session()->flash('success', 'Affectation réactivée.');
    }

    public function setPrimary(string $id, UserAssignmentService $service): void
    {
        $assignment = UserAssignment::query()->findOrFail($id);
        $this->authorize('setPrimary', $assignment);
        $service->setPrimary($assignment);
        session()->flash('success', 'Affectation définie comme principale.');
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId', 'user_id', 'department_id', 'direction_id', 'service_id',
            'position_id', 'supervisor_id', 'end_date', 'reason', 'observations',
        ]);
        $this->start_date = now()->toDateString();
        $this->is_primary = true;
    }

    public function render()
    {
        $exercise = Exercise::current();
        $orgVersion = $exercise
            ? OrganizationVersion::query()->where('exercise_id', $exercise->id)->where('status', 'active')->first()
            : null;

        $orgUnits = $orgVersion
            ? OrganizationUnit::query()->where('version_id', $orgVersion->id)->where('status', 'active')->with('type')->orderBy('code')->get()
            : collect();

        $hierarchy = app(OrganizationUnitHierarchyService::class);

        $query = UserAssignment::query()
            ->with(['user.roles', 'organizationUnit.type', 'position', 'supervisor'])
            ->latest('start_date');

        if ($orgVersion) {
            $query->whereHas('organizationUnit', fn (Builder $q) => $q->where('version_id', $orgVersion->id));
        }

        $this->applyVisibilityScope($query);
        $this->applyFilters($query, $orgUnits, $hierarchy);

        return view('livewire.administration.user-assignments-index', [
            'assignments' => $query->paginate(15),
            'users' => User::query()->where('status', 'active')->orderBy('display_name')->get(),
            'positions' => Position::query()->where('is_active', true)->orderBy('label')->get(),
            'orgUnits' => $orgUnits,
            'departments' => $hierarchy->departments($orgUnits),
            'filterDirections' => $hierarchy->intermediatesForDepartment($orgUnits, $this->filterDepartmentId),
            'filterServices' => $hierarchy->childrenForIntermediate($orgUnits, $this->filterDirectionId),
            'formDirections' => $hierarchy->intermediatesForDepartment($orgUnits, $this->department_id),
            'formServices' => $hierarchy->childrenForIntermediate($orgUnits, $this->direction_id),
            'statuses' => UserAssignmentStatus::cases(),
            'hierarchy' => $hierarchy,
        ]);
    }

    /** @param  Builder<UserAssignment>  $query */
    private function applyVisibilityScope(Builder $query): void
    {
        $user = auth()->user();
        if ($user->can('assignments.manage') || $user->can('assignments.view')) {
            return;
        }

        if ($user->can('assignments.view-own')) {
            $query->where('user_id', $user->id);

            return;
        }

        $scope = app(\App\Services\Security\OrganizationScopeService::class);

        if ($user->can('assignments.view-direction')) {
            $ids = $scope->directionOrganizationUnitIdsFor($user) ?? [];
            $query->whereIn('organization_unit_id', $ids === [] ? ['00000000-0000-0000-0000-000000000000'] : $ids);

            return;
        }

        if ($user->can('assignments.view-service')) {
            $ids = $scope->directOrganizationUnitIdsFor($user) ?? [];
            $query->whereIn('organization_unit_id', $ids === [] ? ['00000000-0000-0000-0000-000000000000'] : $ids);
        }
    }

    /**
     * @param  Builder<UserAssignment>  $query
     * @param  \Illuminate\Support\Collection<int, OrganizationUnit>  $orgUnits
     */
    private function applyFilters(Builder $query, $orgUnits, OrganizationUnitHierarchyService $hierarchy): void
    {
        if ($this->search) {
            $query->whereHas('user', fn (Builder $q) => $q
                ->where('display_name', 'like', "%{$this->search}%")
                ->orWhere('username', 'like', "%{$this->search}%")
                ->orWhere('email', 'like', "%{$this->search}%"));
        }

        if ($this->filterUserId) {
            $query->where('user_id', $this->filterUserId);
        }

        if ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        if ($this->primaryFilter === 'primary') {
            $query->where('is_primary', true);
        } elseif ($this->primaryFilter === 'secondary') {
            $query->where('is_primary', false);
        }

        if ($this->filterPositionId) {
            $query->where('position_id', $this->filterPositionId);
        }

        $unitId = $hierarchy->resolveTargetUnitId(
            $this->filterServiceId,
            $this->filterDirectionId,
            $this->filterDepartmentId,
        );

        if ($this->filterServiceId) {
            $query->where('organization_unit_id', $this->filterServiceId);
        } elseif ($this->filterDirectionId) {
            $ids = app(\App\Services\Security\OrganizationScopeService::class)
                ->withDescendants([$this->filterDirectionId]);
            $query->whereIn('organization_unit_id', $ids);
        } elseif ($this->filterDepartmentId) {
            $ids = app(\App\Services\Security\OrganizationScopeService::class)
                ->withDescendants([$this->filterDepartmentId]);
            $query->whereIn('organization_unit_id', $ids);
        }
    }
}
