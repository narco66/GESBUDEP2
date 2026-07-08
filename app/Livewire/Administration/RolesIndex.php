<?php

namespace App\Livewire\Administration;

use App\Services\Audit\AuditService;
use App\Services\Security\RolePermissionTemplateService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Matrice des permissions par rôle (roles.manage). À la sélection d'un rôle CEEAC, le MODÈLE PRÉDÉFINI de
 * permissions (RolePermissionTemplateService, source unique partagée avec le seeder) est disponible :
 * présélection recommandée, comparaison avec la sélection courante, avertissements sur les permissions
 * sensibles ou incompatibles avec la filière (séparation des fonctions / moindre privilège), confirmation
 * avant suppression massive. Contrôle d'autorisation côté serveur + journalisation de toute modification.
 */
#[Layout('layouts.app')]
#[Title('Rôles & permissions — GESBUDEP')]
class RolesIndex extends Component
{
    public ?string $selectedRole = null;

    /** @var array<int, string> Noms des permissions cochées. */
    public array $selected = [];

    public string $search = '';

    public string $moduleFilter = '';

    public bool $showRemovalConfirm = false;

    /** @var array<int, string> */
    public array $removalPreview = [];

    public function mount(): void
    {
        $this->authorize('roles.manage');
        $templates = app(RolePermissionTemplateService::class);
        // Priorité à un rôle disposant d'un modèle prédéfini.
        $preferred = collect($templates->templatedRoles())->first(fn ($r) => Role::query()->where('name', $r)->exists());
        $role = $preferred ?? Role::query()->orderBy('name')->value('name');
        if ($role) {
            $this->selectRole($role);
        }
    }

    public function selectRole(string $name): void
    {
        $this->selectedRole = $name;
        $this->search = '';
        $this->moduleFilter = '';
        $this->showRemovalConfirm = false;
        $this->loadAssigned();
    }

    /** Recharge la sélection depuis les permissions réellement attribuées au rôle. */
    public function loadAssigned(): void
    {
        $role = Role::findByName($this->selectedRole);
        $this->selected = $role->permissions->pluck('name')->values()->all();
    }

    /** Applique le modèle recommandé (coche exactement les permissions du modèle). */
    public function applyRecommended(): void
    {
        $this->authorize('roles.manage');
        $recommended = app(RolePermissionTemplateService::class)->recommendedFor($this->selectedRole);
        if ($recommended === null) {
            session()->flash('warning', 'Aucun modèle prédéfini pour ce rôle.');

            return;
        }
        // On n'attribue que des permissions qui existent réellement dans le catalogue.
        $existing = Permission::query()->whereIn('name', $recommended)->pluck('name')->all();
        $this->selected = array_values($existing);
    }

    /** Annule les modifications non enregistrées. */
    public function resetSelection(): void
    {
        $this->loadAssigned();
        session()->flash('info', 'Sélection réinitialisée sur les permissions enregistrées.');
    }

    /** Vérifie l'ampleur des retraits avant d'enregistrer ; demande confirmation si suppression massive. */
    public function attemptSave(): void
    {
        $this->authorize('roles.manage');
        $assigned = Role::findByName($this->selectedRole)->permissions->pluck('name')->all();
        $removed = array_values(array_diff($assigned, $this->selected));

        $massRemoval = count($removed) >= 5 || ($this->selected === [] && $assigned !== []);
        if ($massRemoval) {
            $this->removalPreview = $removed;
            $this->showRemovalConfirm = true;

            return;
        }

        $this->performSave();
    }

    public function confirmRemoval(): void
    {
        $this->performSave();
    }

    public function cancelRemoval(): void
    {
        $this->showRemovalConfirm = false;
        $this->removalPreview = [];
    }

    private function performSave(): void
    {
        $this->authorize('roles.manage');
        $role = Role::findByName($this->selectedRole);
        $before = $role->permissions->pluck('name')->values()->all();

        // Seules les permissions existantes sont synchronisées (anti-injection de clés inconnues).
        $target = Permission::query()->whereIn('name', $this->selected)->pluck('name')->values()->all();
        $role->syncPermissions($target);

        $added = array_values(array_diff($target, $before));
        $removed = array_values(array_diff($before, $target));

        // Journalisation de toute modification de la matrice des permissions.
        app(AuditService::class)->log('role.permissions_updated', $role,
            ['permissions' => $before],
            ['permissions' => $target, 'added' => $added, 'removed' => $removed],
        );

        $this->showRemovalConfirm = false;
        $this->removalPreview = [];
        session()->flash('success', 'Permissions mises à jour pour « '.$role->name.' » ('.count($added).' ajout(s), '.count($removed).' retrait(s)).');
    }

    public function render()
    {
        $templates = app(RolePermissionTemplateService::class);
        $recommended = $this->selectedRole ? $templates->recommendedFor($this->selectedRole) : null;
        $recommended ??= [];

        $permissions = Permission::query()->orderBy('name')->pluck('name');

        $rows = $permissions
            ->map(fn (string $name) => [
                'name' => $name,
                'module' => $templates->moduleOf($name),
                'description' => $templates->describe($name),
                'sensitive' => $templates->isSensitive($name),
                'recommended' => in_array($name, $recommended, true),
                'checked' => in_array($name, $this->selected, true),
            ])
            ->filter(function (array $r) {
                if ($this->moduleFilter !== '' && $r['module'] !== $this->moduleFilter) {
                    return false;
                }
                if ($this->search !== '') {
                    $needle = Str::lower($this->search);

                    return str_contains(Str::lower($r['name']), $needle) || str_contains(Str::lower($r['description']), $needle);
                }

                return true;
            });

        $groups = $rows->groupBy('module')->sortKeys();

        // Comparaison sélection courante ↔ modèle recommandé.
        $addedVsRec = array_values(array_diff($this->selected, $recommended));
        $missingVsRec = array_values(array_diff($recommended, $this->selected));

        // Avertissements : permissions sensibles et incompatibles avec la filière.
        $forbidden = $this->selectedRole ? $templates->forbiddenFor($this->selectedRole, $this->selected) : [];
        $sensitiveSelected = collect($this->selected)->filter(fn ($p) => $templates->isSensitive($p))->values()->all();

        return view('livewire.administration.roles-index', [
            'roles' => Role::query()->orderBy('name')->get(),
            'groups' => $groups,
            'modules' => $permissions->map(fn ($p) => $templates->moduleOf($p))->unique()->sort()->values(),
            'hasTemplate' => $this->selectedRole ? $templates->hasTemplate($this->selectedRole) : false,
            'recommendedCount' => count($recommended),
            'selectedCount' => count($this->selected),
            'totalCount' => $permissions->count(),
            'addedVsRec' => $addedVsRec,
            'missingVsRec' => $missingVsRec,
            'forbiddenSelected' => $forbidden,
            'sensitiveSelected' => $sensitiveSelected,
        ]);
    }
}
