<div>
    <x-page-header
        title="Rôles & permissions"
        description="Matrice des habilitations : sélectionnez un rôle, appliquez son modèle recommandé et ajustez ses permissions."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Rôles & permissions']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="key" :href="route('administration.habilitations')">Habilitations CEEAC</x-button>
        </x-slot:actions>
    </x-page-header>

    @foreach (['success' => 'check-circle', 'info' => 'info', 'warning' => 'exclamation'] as $type => $icon)
        @if (session($type))
            <div class="mb-4"><x-info-box :icon="$icon" :title="ucfirst($type)">{{ session($type) }}</x-info-box></div>
        @endif
    @endforeach

    <div class="grid gap-6 lg:grid-cols-4">
        {{-- Liste des rôles --}}
        <x-card :padding="false" class="lg:col-span-1">
            <div class="border-b border-border px-4 py-3">
                <p class="text-[13px] font-semibold uppercase tracking-wide text-primary-900">Rôles</p>
            </div>
            <div class="max-h-[40rem] overflow-y-auto">
                @forelse ($roles as $role)
                    <button type="button" wire:click="selectRole('{{ $role->name }}')" wire:key="role-{{ $role->id }}"
                        class="focus-ring flex w-full items-center justify-between gap-2 border-b border-border px-4 py-3 text-left text-sm transition
                            {{ $selectedRole === $role->name ? 'bg-primary-50 font-semibold text-primary-800' : 'text-ink hover:bg-canvas' }}">
                        <span class="flex items-center gap-2 truncate">
                            <x-icon name="key" class="h-4 w-4 shrink-0 {{ $selectedRole === $role->name ? 'text-primary-700' : 'text-muted-soft' }}" />
                            <span class="truncate capitalize">{{ str_replace(['_', '-'], ' ', $role->name) }}</span>
                        </span>
                        <span class="shrink-0 text-[11px] text-muted-soft">{{ $role->permissions_count ?? $role->permissions->count() }}</span>
                    </button>
                @empty
                    <x-empty-state icon="key" title="Aucun rôle" description="Aucun rôle n'est défini." />
                @endforelse
            </div>
        </x-card>

        {{-- Permissions du rôle sélectionné --}}
        <x-card :padding="false" class="lg:col-span-3">
            @if (! $selectedRole)
                <x-empty-state icon="key" title="Sélectionnez un rôle"
                    description="Choisissez un rôle pour consulter et ajuster ses permissions." />
            @else
                <div x-data="{ allOpen: true }">
                    {{-- En-tête + compteur + enregistrer --}}
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-3.5">
                        <h2 class="flex items-center gap-2 text-[13px] font-semibold uppercase tracking-wide text-primary-900">
                            <span class="h-4 w-1 rounded-full bg-primary-700"></span>
                            Permissions — <span class="capitalize">{{ str_replace(['_', '-'], ' ', $selectedRole) }}</span>
                        </h2>
                        <div class="flex items-center gap-2">
                            <x-badge variant="primary">{{ $selectedCount }} / {{ $totalCount }} sélectionnée(s)</x-badge>
                            @can('roles.manage')
                                <x-button wire:click="attemptSave" icon="check" size="sm">Enregistrer</x-button>
                            @endcan
                        </div>
                    </div>

                    {{-- Barre d'outils --}}
                    <div class="flex flex-wrap items-center gap-2 border-b border-border bg-canvas px-5 py-3">
                        <div class="min-w-48 flex-1">
                            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Rechercher une permission…"
                                class="gb-input" aria-label="Rechercher une permission">
                        </div>
                        <select wire:model.live="moduleFilter" class="gb-input max-w-56" aria-label="Filtrer par module">
                            <option value="">Tous les modules</option>
                            @foreach ($modules as $module)
                                <option value="{{ $module }}">{{ $module }}</option>
                            @endforeach
                        </select>
                        @can('roles.manage')
                            <x-button variant="secondary" size="sm" icon="check-circle" wire:click="applyRecommended">Appliquer les permissions recommandées</x-button>
                            <x-button variant="ghost" size="sm" icon="refresh" wire:click="resetSelection">Réinitialiser</x-button>
                        @endcan
                        <x-button variant="ghost" size="sm" icon="chevron-down"
                            x-on:click="allOpen = !allOpen; $dispatch('toggle-all', { open: allOpen })"
                            x-text="allOpen ? 'Tout réduire' : 'Tout développer'">Tout développer/réduire</x-button>
                    </div>

                    {{-- Avertissements & comparaison --}}
                    <div class="space-y-3 px-5 pt-4">
                        @if (! $hasTemplate)
                            <x-info-box icon="exclamation" title="Aucun modèle prédéfini">
                                Ce rôle ne dispose pas d'un modèle de permissions CEEAC. Les permissions restent modifiables manuellement.
                            </x-info-box>
                        @endif

                        @if (! empty($forbiddenSelected))
                            <x-alert variant="danger" title="Permissions incompatibles avec la filière (séparation des fonctions)">
                                <p>Les permissions suivantes ne devraient pas être attribuées à ce rôle :</p>
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($forbiddenSelected as $perm)
                                        <span class="rounded bg-danger-100 px-2 py-0.5 font-mono text-[11px] text-danger-700">{{ $perm }}</span>
                                    @endforeach
                                </div>
                            </x-alert>
                        @endif

                        @if ($hasTemplate && (! empty($addedVsRec) || ! empty($missingVsRec)))
                            <x-alert variant="warning" title="Écart avec le modèle recommandé">
                                <div class="flex flex-wrap gap-4 text-xs">
                                    <span><strong>{{ count($addedVsRec) }}</strong> hors modèle</span>
                                    <span><strong>{{ count($missingVsRec) }}</strong> recommandée(s) non cochée(s)</span>
                                </div>
                            </x-alert>
                        @endif

                        @if (! empty($sensitiveSelected))
                            <x-info-box icon="exclamation" title="Permissions sensibles sélectionnées">
                                {{ count($sensitiveSelected) }} permission(s) sensible(s) (validation, signature, exécution, administration) sont cochées.
                            </x-info-box>
                        @endif
                    </div>

                    {{-- Groupes de permissions par module --}}
                    <div class="max-h-[40rem] space-y-4 overflow-y-auto p-5">
                        @forelse ($groups as $module => $perms)
                            <div wire:key="group-{{ $loop->index }}" x-data="{ open: true }"
                                x-on:toggle-all.window="open = $event.detail.open">
                                <button type="button" x-on:click="open = !open"
                                    class="mb-2 flex w-full items-center justify-between gap-2 rounded-lg bg-canvas px-3 py-2 text-left">
                                    <span class="flex items-center gap-2">
                                        <x-icon name="chevron-right" class="h-4 w-4 text-muted transition" x-bind:class="open ? 'rotate-90' : ''" />
                                        <span class="text-xs font-semibold uppercase tracking-wide text-primary-900">{{ $module }}</span>
                                        <x-badge variant="neutral" size="sm">{{ $perms->count() }}</x-badge>
                                    </span>
                                </button>
                                <div x-show="open" class="grid gap-2 sm:grid-cols-2">
                                    @foreach ($perms as $perm)
                                        <label wire:key="perm-{{ $perm['name'] }}"
                                            class="flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2 text-sm transition hover:bg-canvas
                                                {{ in_array($perm['name'], $forbiddenSelected, true) ? 'border-danger-200 bg-danger-50' : 'border-border has-checked:border-primary-300 has-checked:bg-primary-50' }}">
                                            <input type="checkbox" wire:model.live="selected" value="{{ $perm['name'] }}"
                                                class="focus-ring mt-0.5 h-4 w-4 rounded border-border-strong text-primary-600"
                                                aria-label="{{ $perm['name'] }}">
                                            <span class="min-w-0 flex-1">
                                                <span class="flex items-center gap-1.5">
                                                    <span class="truncate font-mono text-[12px] text-ink">{{ $perm['name'] }}</span>
                                                    @if ($perm['recommended'])
                                                        <x-badge variant="success" size="sm">Recommandé</x-badge>
                                                    @endif
                                                    @if ($perm['sensitive'])
                                                        <x-badge variant="amber" size="sm">Sensible</x-badge>
                                                    @endif
                                                </span>
                                                <span class="mt-0.5 block truncate text-xs text-muted">{{ $perm['description'] }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <x-empty-state icon="search" title="Aucune permission" description="Aucune permission ne correspond au filtre." />
                        @endforelse
                    </div>
                </div>
            @endif
        </x-card>
    </div>

    {{-- Confirmation avant suppression massive --}}
    @if ($showRemovalConfirm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" wire:key="removal-confirm">
            <div class="w-full max-w-lg rounded-xl border border-border bg-surface shadow-xl">
                <div class="flex items-center gap-2 border-b border-border px-5 py-3.5">
                    <x-icon name="exclamation" class="h-5 w-5 text-warning-600" />
                    <h3 class="text-sm font-semibold text-ink">Confirmer le retrait de permissions</h3>
                </div>
                <div class="px-5 py-4">
                    <p class="text-sm text-muted">Vous êtes sur le point de retirer <strong>{{ count($removalPreview) }}</strong> permission(s) au rôle « <span class="capitalize">{{ str_replace(['_', '-'], ' ', $selectedRole) }}</span> ». Cette action est journalisée.</p>
                    <div class="mt-3 flex max-h-40 flex-wrap gap-1.5 overflow-y-auto">
                        @foreach ($removalPreview as $perm)
                            <span class="rounded bg-danger-50 px-2 py-0.5 font-mono text-[11px] text-danger-700">{{ $perm }}</span>
                        @endforeach
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-border px-5 py-3">
                    <x-button variant="secondary" size="sm" wire:click="cancelRemoval">Annuler</x-button>
                    <x-button variant="danger" size="sm" icon="check" wire:click="confirmRemoval">Confirmer et enregistrer</x-button>
                </div>
            </div>
        </div>
    @endif
</div>
