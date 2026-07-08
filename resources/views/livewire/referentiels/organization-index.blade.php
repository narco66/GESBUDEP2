<div>
    <x-page-header
        title="Structure organisationnelle"
        description="Consultez et gérez l'organigramme de la Commission de la CEEAC."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Référentiels'], ['label' => 'Structure organisationnelle']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="download">Exporter</x-button>
            @can('organization.manage')
                @if ($version)
                    <x-button wire:click="openCreate" icon="plus">Nouvel élément</x-button>
                @endif
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Total des unités" :value="$stats['total']" sub="Unités enregistrées" color="primary" icon="folder" />
    </div>

    @if (! $version)
        <x-card>
            <x-empty-state
                icon="folder"
                title="Aucune structure organisationnelle active"
                description="Aucune version organisationnelle n'est active pour l'exercice courant." />
        </x-card>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Colonne gauche : organigramme --}}
            <x-card title="Organigramme" :padding="false" class="lg:col-span-2">
                <div class="border-b border-border p-4">
                    <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher une unité (code, libellé)…" />
                </div>
                <div class="max-h-150 divide-y divide-border overflow-y-auto">
                    @forelse ($units as $unit)
                        @include('livewire.referentiels.partials.organization-tree', ['unit' => $unit, 'depth' => 0])
                    @empty
                        <x-empty-state
                            icon="folder"
                            title="Aucune unité organisationnelle"
                            description="Aucune unité ne correspond à votre recherche. Ajoutez-en une pour composer l'organigramme.">
                            @can('organization.manage')
                                <x-button wire:click="openCreate" icon="plus">Nouvel élément</x-button>
                            @endcan
                        </x-empty-state>
                    @endforelse
                </div>
            </x-card>

            {{-- Colonne droite : détail de l'unité sélectionnée --}}
            <x-card title="Détail de l'unité sélectionnée">
                @if ($selected)
                    @php
                        $palette = ['primary', 'success', 'violet', 'warning', 'teal'];
                        $detailVariant = $palette[((int) ($selected->type?->hierarchy_level ?? 0)) % count($palette)];
                    @endphp
                    <dl class="space-y-4 text-sm">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted">Code</dt>
                            <dd class="mt-0.5 font-semibold text-primary-700">{{ $selected->code }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted">Libellé</dt>
                            <dd class="mt-0.5 text-ink">{{ $selected->label }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted">Sigle</dt>
                            <dd class="mt-0.5 text-ink">{{ $selected->short_label ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted">Type</dt>
                            <dd class="mt-1">
                                @if ($selected->type)
                                    <x-badge :variant="$detailVariant">{{ $selected->type->label }}</x-badge>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted">Unité parente</dt>
                            <dd class="mt-0.5 text-ink">
                                @if ($selected->parent)
                                    <span class="font-medium text-primary-700">{{ $selected->parent->code }}</span>
                                    <span class="text-muted"> — {{ $selected->parent->short_label ?: $selected->parent->label }}</span>
                                @else
                                    <span class="text-muted">Unité racine</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted">Statut</dt>
                            <dd class="mt-1"><x-badge-statut :status="$selected->status" /></dd>
                        </div>
                    </dl>

                    @can('organization.manage')
                        <div class="mt-6 flex flex-wrap gap-2 border-t border-border pt-4">
                            <x-button variant="secondary" size="sm" icon="pencil" wire:click="openEdit('{{ $selected->id }}')">Modifier</x-button>
                            <x-button variant="ghost" size="sm" icon="plus" wire:click="openCreate('{{ $selected->id }}')">Ajouter une sous-unité</x-button>
                        </div>
                    @endcan
                @else
                    <x-empty-state
                        icon="eye"
                        title="Aucune unité sélectionnée"
                        description="Sélectionnez une unité dans l'organigramme pour afficher son détail." />
                @endif
            </x-card>
        </div>
    @endif

    {{-- Modale création / édition --}}
    <x-modal :feedback="$modalFeedback ?? null" :show="$showModal" :title="$editingId ? 'Modifier l\'unité' : 'Nouvel élément'" size="lg">
        <div class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input label="Code" name="code" required wire:model="code" placeholder="Ex : DAF" />
                <x-form.select label="Type" name="type_id" required wire:model="type_id">
                    @foreach ($types as $type)
                        <option value="{{ $type->id }}">{{ $type->label }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <x-form.input label="Libellé" name="label" required wire:model="label" placeholder="Ex : Direction de l'administration et des finances" />
            <x-form.input label="Sigle" name="short_label" wire:model="short_label" placeholder="Ex : DAF" />
            <x-form.select label="Statut" name="status" wire:model="status">
                <option value="active">Actif</option>
                <option value="inactive">Inactif</option>
            </x-form.select>
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check">Enregistrer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
