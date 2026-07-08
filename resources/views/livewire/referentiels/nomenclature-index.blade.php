@php
    // Libellé + variante <x-badge> par niveau de nomenclature.
    $levelTypes = [
        1 => ['label' => 'Titre', 'variant' => 'primary'],
        2 => ['label' => 'Article', 'variant' => 'success'],
        3 => ['label' => 'Paragraphe', 'variant' => 'violet'],
        4 => ['label' => 'Rubrique', 'variant' => 'amber'],
    ];
@endphp

<div>
    <x-page-header
        title="Nomenclature budgétaire"
        description="Consultez et gérez la nomenclature budgétaire par nature économique."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Référentiels financiers'], ['label' => 'Nomenclature budgétaire']]"
    >
        <x-slot:actions>
            <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                <x-button variant="secondary" icon="download" icon-trailing="chevron-down" @click="open = !open">Exporter</x-button>
                <div x-show="open" x-cloak class="absolute right-0 z-20 mt-1 w-48 rounded-lg border border-border bg-surface py-1 shadow-md">
                    <a href="{{ route('referentiels.nomenclature.export.csv') }}" class="focus-ring flex items-center gap-2 px-3 py-2 text-sm text-ink hover:bg-canvas">
                        <x-icon name="download" class="h-4 w-4 text-muted" /> Exporter en CSV
                    </a>
                    <a href="{{ route('referentiels.nomenclature.export.pdf') }}" target="_blank" class="focus-ring flex items-center gap-2 px-3 py-2 text-sm text-ink hover:bg-canvas">
                        <x-icon name="document" class="h-4 w-4 text-muted" /> Exporter en PDF
                    </a>
                </div>
            </div>
            @can('imports.manage')
                <x-button variant="secondary" icon="upload" :href="route('administration.imports', ['type' => 'nomenclature_budgetaire'])">Importer</x-button>
            @endcan
            @can('nomenclature.manage')
                @if ($version)
                    <x-button wire:click="openCreate" icon="plus">Nouvel élément</x-button>
                @endif
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <x-stat-card label="Total éléments" :value="$stats['total']" sub="Éléments de la nomenclature" color="primary" icon="database" />
        <x-stat-card label="Chapitres" :value="$stats['chapters']" sub="Niveau 1" color="success" icon="folder" />
    </div>

    @if (! $version)
        <x-card>
            <x-empty-state
                icon="database"
                title="Aucune nomenclature active"
                description="Aucune version de nomenclature n'est active pour l'exercice courant. Importez ou activez une version via le module d'importation."
            />
        </x-card>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Arbre --}}
            <x-card title="Arbre de la nomenclature" accent :padding="false" class="lg:col-span-2">
                <div class="border-b border-border p-3">
                    <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (code ou libellé)…" />
                </div>
                <div>
                    @forelse ($items as $chapter)
                        @include('livewire.referentiels.partials.nomenclature-tree', ['item' => $chapter, 'depth' => 0, 'levelTypes' => $levelTypes])
                    @empty
                        <x-empty-state
                            icon="flow"
                            title="Aucun élément de nomenclature"
                            description="Aucun élément ne correspond à votre recherche. Créez un premier élément pour commencer."
                        >
                            @can('nomenclature.manage')
                                <x-button wire:click="openCreate" icon="plus">Nouvel élément</x-button>
                            @endcan
                        </x-empty-state>
                    @endforelse
                </div>
            </x-card>

            {{-- Détail --}}
            <x-card title="Détail de l'élément sélectionné" accent>
                @if ($selected)
                    @php $selType = $levelTypes[$selected->level_no] ?? null; @endphp
                    <dl class="space-y-4 text-sm">
                        <div>
                            <dt class="text-xs font-medium text-muted">Code</dt>
                            <dd class="mt-1 text-base font-semibold text-primary-700">{{ $selected->account_code ?? $selected->code }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-muted">Libellé</dt>
                            <dd class="mt-1 text-ink">{{ $selected->label }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-muted">Niveau</dt>
                            <dd class="mt-1">
                                @if ($selType)
                                    <x-badge :variant="$selType['variant']">{{ $selType['label'] }}</x-badge>
                                @else
                                    <span class="text-ink">{{ $selected->level_no }}</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-muted">Élément parent</dt>
                            <dd class="mt-1 text-ink">
                                @if ($selected->parent)
                                    <span class="font-medium text-ink-soft">{{ $selected->parent->account_code ?? $selected->parent->code }}</span>
                                    <span class="text-muted"> — {{ $selected->parent->label }}</span>
                                @else
                                    <span class="text-muted-soft">Élément racine</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-muted">Statut</dt>
                            <dd class="mt-1"><x-badge-statut :status="$selected->status" /></dd>
                        </div>
                    </dl>

                    @can('nomenclature.manage')
                        <div class="mt-6 flex flex-wrap gap-2 border-t border-border pt-4">
                            <x-button variant="secondary" icon="pencil" wire:click="openEdit('{{ $selected->id }}')">Modifier</x-button>
                            <x-button variant="ghost" icon="plus" wire:click="openCreate('{{ $selected->id }}')">Ajouter un enfant</x-button>
                        </div>
                    @endcan
                @else
                    <x-empty-state
                        icon="document"
                        title="Aucun élément sélectionné"
                        description="Sélectionnez un élément dans l'arborescence pour afficher son détail."
                    />
                @endif
            </x-card>
        </div>
    @endif

    {{-- Modale création / édition --}}
    <x-modal :feedback="$modalFeedback ?? null" :show="$showModal" :title="$editingId ? 'Modifier l\'élément' : 'Nouvel élément'" size="lg">
        <div class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input label="Code" name="code" required wire:model="code" placeholder="Ex : 60" />
                <x-form.select label="Niveau" name="level_no" required wire:model="level_no">
                    @foreach ($levelTypes as $lvl => $type)
                        <option value="{{ $lvl }}">{{ $type['label'] }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <x-form.input label="Libellé" name="label" required wire:model="label" placeholder="Ex : Achats de biens et services" />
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
