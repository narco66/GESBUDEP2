@php
    $levelVariant = fn ($lvl) => [1 => 'primary', 2 => 'success', 3 => 'violet', 4 => 'warning'][$lvl] ?? 'neutral';
@endphp

<div>
    <x-page-header
        title="Plan Annuel de Performance"
        description="Consultez le PAP aligné sur le cadre RBM de l'exercice courant."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Planification & Performance'],
            ['label' => 'Plan Annuel de Performance'],
        ]"
    >
        <x-slot:actions>
            @can('imports.manage')
                <x-button icon="upload" :href="route('administration.imports', ['type' => 'pap'])">Importer le PAP</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Activités planifiées" :value="$papItems->count()" sub="Éléments budgétisés" color="primary" icon="clipboard" />
        <x-stat-card label="Coût total planifié" :value="\App\Support\Format::montant($totalPlanned)" color="success" icon="wallet" />
        <x-stat-card label="Version du PAP" :value="$papVersion ? 'v' . $papVersion->version_no : '—'" sub="Version approuvée" color="violet" icon="document" />
        <x-stat-card label="Exercice" :value="$exercise?->fiscal_year ?? '—'" sub="Exercice courant" color="teal" icon="calendar" />
    </div>

    @if (! $papVersion)
        <x-card :padding="false">
            <x-empty-state icon="document" title="Aucun PAP approuvé"
                description="Aucun Plan Annuel de Performance approuvé n'est disponible pour l'exercice courant." />
        </x-card>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Arbre RBM --}}
            <x-card :padding="false" class="lg:col-span-2">
                <x-slot:title>Cadre de résultats (RBM)</x-slot:title>
                <div class="border-b border-border p-4">
                    <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher un pilier, produit ou activité…" />
                </div>
                <div class="max-h-144 overflow-y-auto py-1">
                    @forelse ($roots as $node)
                        @include('livewire.planification.partials.rbm-tree', ['node' => $node, 'papItems' => $papItems, 'depth' => 0])
                    @empty
                        <x-empty-state icon="search" title="Aucun résultat"
                            description="Aucun élément du cadre RBM ne correspond à votre recherche." />
                    @endforelse
                </div>
            </x-card>

            {{-- Détail du nœud sélectionné --}}
            <x-card :padding="false">
                <x-slot:title>Détail du nœud</x-slot:title>
                @if ($selected)
                    @php $lvl = $selected->nodeType?->level_no; @endphp
                    <div class="space-y-5 p-5">
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($selected->nodeType)
                                <x-badge :variant="$levelVariant($lvl)" dot>{{ $selected->nodeType->label }}</x-badge>
                            @endif
                            @if ($selectedPapItem)
                                <x-badge-statut :status="$selectedPapItem->status" />
                            @endif
                        </div>

                        <div>
                            <span class="rounded bg-canvas px-2 py-0.5 font-mono text-xs text-muted">{{ $selected->code }}</span>
                            <h3 class="mt-2 text-base font-semibold text-ink">{{ $selected->label }}</h3>
                            @if ($selected->description)
                                <p class="mt-1 text-sm text-muted">{{ $selected->description }}</p>
                            @endif
                        </div>

                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            @if ($selected->organizationUnit)
                                <div class="col-span-2">
                                    <dt class="text-xs font-medium text-muted">Structure responsable</dt>
                                    <dd class="mt-0.5 text-ink">{{ $selected->organizationUnit->short_label ?? $selected->organizationUnit->label }}</dd>
                                </div>
                            @endif
                            @if ($selectedPapItem)
                                @if ($selectedPapItem->start_date || $selectedPapItem->end_date)
                                    <div>
                                        <dt class="text-xs font-medium text-muted">Période</dt>
                                        <dd class="mt-0.5 text-ink">@dateFr($selectedPapItem->start_date) — @dateFr($selectedPapItem->end_date)</dd>
                                    </div>
                                @endif
                                <div>
                                    <dt class="text-xs font-medium text-muted">Coût planifié</dt>
                                    <dd class="mt-0.5 font-semibold tabular text-ink">@montant($selectedPapItem->planned_cost)</dd>
                                </div>
                            @endif
                        </dl>

                        @unless ($selectedPapItem)
                            <p class="rounded-lg border border-border bg-canvas px-3 py-2 text-xs text-muted">
                                Élément de cadre logique non budgétisé au niveau activité.
                            </p>
                        @endunless

                        {{-- Indicateurs associés --}}
                        @if ($selected->indicators->isNotEmpty())
                            <div>
                                <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">Indicateurs associés</h4>
                                <div class="overflow-x-auto">
                                    <table class="gb-table">
                                        <thead>
                                            <tr>
                                                <th>Code</th>
                                                <th>Libellé</th>
                                                <th class="num">Référence</th>
                                                <th>Statut</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($selected->indicators as $indicator)
                                                <tr wire:key="sel-ind-{{ $indicator->id }}">
                                                    <td class="font-mono text-xs text-muted">{{ $indicator->code }}</td>
                                                    <td class="text-ink">{{ $indicator->label }}</td>
                                                    <td class="num tabular">{{ \App\Support\Format::money($indicator->baseline_value) }} {{ $indicator->unit?->symbol }}</td>
                                                    <td><x-badge-statut :status="$indicator->status" /></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                    </div>
                @else
                    <x-empty-state icon="flow" title="Aucun nœud sélectionné"
                        description="Sélectionnez un élément dans le cadre de résultats pour afficher son détail." />
                @endif
            </x-card>
        </div>
    @endif
</div>
