<?php

namespace App\Livewire\Administration;

use App\Enums\RoleCategory;
use App\Models\ApprovalLimit;
use App\Models\Delegation;
use App\Models\RoleIncompatibility;
use App\Models\RoleProfile;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Matrice des HABILITATIONS CEEAC (Lot 8) : vue consolidée, en lecture seule, des 16 rôles hiérarchiques
 * (profils : code, filière, grade, périmètre par défaut, nombre de permissions), de la matrice des
 * incompatibilités par filière, de l'échelle des plafonds d'autorisation et du détail des permissions
 * d'un rôle sélectionné. Restitue le socle construit aux lots 1, 4 et 6.
 */
#[Layout('layouts.app')]
#[Title('Habilitations CEEAC — GESBUDEP')]
class HabilitationsMatrix extends Component
{
    public ?string $selectedRoleId = null;

    public function mount(): void
    {
        $this->authorize('roles.manage');
    }

    public function selectRole(string $id): void
    {
        $this->selectedRoleId = $this->selectedRoleId === $id ? null : $id;
    }

    public function render()
    {
        $profiles = RoleProfile::query()
            ->with('role.permissions')
            ->orderBy('category')
            ->orderBy('grade_level')
            ->get();

        $selected = $this->selectedRoleId ? $profiles->firstWhere('id', $this->selectedRoleId) : null;

        return view('livewire.administration.habilitations-matrix', [
            'profiles' => $profiles,
            'selected' => $selected,
            'categoryLabel' => fn (?string $c) => $c ? (RoleCategory::tryFrom($c)?->label() ?? $c) : '—',
            'incompatibilities' => RoleIncompatibility::query()
                ->where('kind', 'category')->where('is_active', true)->orderBy('ref_a')->get(),
            'limits' => ApprovalLimit::query()
                ->where('is_active', true)->orderBy('operation')->orderByRaw('max_amount is null desc')->orderBy('max_amount')->get(),
            'stats' => [
                'roles' => $profiles->count(),
                'incompatibilities' => RoleIncompatibility::query()->where('is_active', true)->count(),
                'limits' => ApprovalLimit::query()->where('is_active', true)->count(),
                'delegations' => Delegation::query()->activeOn(now()->toDateString())->count(),
            ],
        ]);
    }
}
