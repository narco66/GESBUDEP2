<?php

namespace App\Livewire\Administration;

use App\Models\Delegation;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

#[Layout('layouts.app')]
#[Title('Délégations — GESBUDEP')]
class DelegationsIndex extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public bool $showModal = false;

    public ?string $delegator_id = null;

    public ?string $delegate_id = null;

    public ?string $role_id = null;

    public ?string $organization_unit_id = null;

    public string $validation_level = 'both';

    public string $start_at = '';

    public string $end_at = '';

    public string $reason = '';

    public function mount(): void
    {
        $this->authorize('delegations.manage');
        $this->start_at = now()->toDateString();
        $this->end_at = now()->addMonth()->toDateString();
    }

    public function openCreate(): void
    {
        $this->clearModalFeedback();
        $this->reset(['delegator_id', 'delegate_id', 'role_id', 'organization_unit_id', 'validation_level', 'reason']);
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->handleModalAction(function () {
            $data = $this->validate([
                'delegator_id' => 'required|uuid|exists:users,id',
                'delegate_id' => 'required|uuid|exists:users,id|different:delegator_id',
                'role_id' => 'required|exists:roles,id',
                'organization_unit_id' => 'required|uuid|exists:organization_units,id',
                'validation_level' => 'required|in:n1,n2,both',
                'start_at' => 'required|date',
                'end_at' => 'required|date|after:start_at',
                'reason' => 'nullable|string|max:500',
            ]);

            Delegation::query()->create(array_merge($data, [
                'status' => 'active',
                'approved_by' => auth()->id(),
            ]));
        }, 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->reset(['delegator_id', 'delegate_id', 'role_id', 'organization_unit_id', 'validation_level', 'reason']);
        });
    }

    public function render()
    {
        return view('livewire.administration.delegations-index', [
            'delegations' => Delegation::query()->with(['delegator', 'delegate', 'role', 'organizationUnit'])->latest()->paginate(12),
            'users' => User::query()->where('status', 'active')->orderBy('display_name')->get(),
            'roles' => Role::query()->orderBy('name')->get(),
            'organizationUnits' => OrganizationUnit::query()->orderBy('code')->get(['id', 'code', 'label']),
        ]);
    }
}
