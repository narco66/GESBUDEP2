<?php

namespace App\Livewire\Administration;

use App\Enums\ApprovalOperation;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Security\AccessDecisionService;
use App\Services\Security\EffectiveAuthorityService;
use App\Services\Security\OrganizationScopeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Permission;

/**
 * SIMULATEUR D'ACCÈS (Lot 8) : rejoue le moteur de décision composite (AccessDecisionService) pour une
 * personne, une permission et un contexte (périmètre / opération / montant) donnés, et restitue la
 * décision motivée (autorisée / refusée + motif + escalade) ainsi que l'autorité effective de la personne
 * (rôles effectifs, nombre de permissions, périmètre). La simulation n'écrit PAS dans authorization_logs.
 */
#[Layout('layouts.app')]
#[Title("Simulateur d'accès — GESBUDEP")]
class AccessSimulator extends Component
{
    public ?string $userId = null;

    public string $permission = '';

    public ?string $organizationUnitId = null;

    public string $operation = '';

    public ?string $amount = null;

    /** @var array{allowed:bool, reason:?string, detail:?string, escalation:?array}|null */
    public ?array $result = null;

    public function mount(): void
    {
        $this->authorize('roles.manage');
    }

    public function updated(string $property): void
    {
        // Toute modification de l'entrée invalide le résultat précédent.
        if ($property !== 'result') {
            $this->result = null;
        }
    }

    public function simulate(): void
    {
        $this->authorize('roles.manage');
        $this->validate([
            'userId' => 'required',
            'permission' => 'required|string',
        ], [], ['userId' => 'personne', 'permission' => 'permission']);

        $user = User::query()->findOrFail($this->userId);

        $context = ['log' => false];
        if ($this->organizationUnitId) {
            $context['organization_unit_id'] = $this->organizationUnitId;
        }
        if ($this->operation !== '') {
            $context['operation'] = $this->operation;
        }
        if ($this->amount !== null && $this->amount !== '') {
            $context['amount'] = (float) str_replace([' ', ','], ['', '.'], $this->amount);
        }

        $decision = app(AccessDecisionService::class)->decide($user, $this->permission, $context);

        $this->result = [
            'allowed' => $decision->allowed,
            'reason' => $decision->reason,
            'detail' => $decision->detail,
            'escalation' => $decision->escalation,
        ];
    }

    public function render()
    {
        $selectedUser = $this->userId ? User::query()->find($this->userId) : null;
        $effective = null;
        if ($selectedUser) {
            $authority = app(EffectiveAuthorityService::class);
            $perimeter = app(OrganizationScopeService::class)->organizationUnitIdsFor($selectedUser);
            $effective = [
                'roles' => $authority->effectiveRoles($selectedUser),
                'permission_count' => count($authority->effectivePermissions($selectedUser)),
                'perimeter' => $perimeter === null
                    ? null
                    : OrganizationUnit::query()->whereIn('id', $perimeter)->orderBy('code')->pluck('code')->all(),
            ];
        }

        return view('livewire.administration.access-simulator', [
            'users' => User::query()->orderBy('display_name')->get(['id', 'display_name', 'username']),
            'permissions' => Permission::query()->orderBy('name')->pluck('name'),
            'units' => OrganizationUnit::query()->where('status', 'active')->orderBy('code')->get(['id', 'code', 'label']),
            'operations' => ApprovalOperation::cases(),
            'selectedUser' => $selectedUser,
            'effective' => $effective,
        ]);
    }
}
