<div>
    <x-page-header
        title="Indicateurs de performance"
        description="Indicateurs rattachés aux produits et effets du cadre RBM de l'exercice courant."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Planification & Performance'],
            ['label' => 'Indicateurs'],
        ]"
    />

    @if (! $rbmVersion)
        <x-card :padding="false">
            <x-empty-state icon="chart" title="Aucun cadre RBM actif"
                description="Aucun cadre RBM approuvé n'est disponible — les indicateurs ne sont pas encore accessibles." />
        </x-card>
    @else
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-stat-card label="Indicateurs de performance" :value="$indicators->total()" sub="Rattachés au cadre RBM" color="primary" icon="chart" />
            <x-stat-card label="Version RBM" :value="'v' . $rbmVersion->version_no" sub="Cadre approuvé" color="violet" icon="flow" />
            <x-stat-card label="Exercice" :value="$exercise?->fiscal_year ?? '—'" sub="Exercice courant" color="teal" icon="calendar" />
        </div>

        <x-card :padding="false">
            <x-toolbar>
                <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher un indicateur (code, libellé)…" />
                <x-slot:filters>
                    <x-button variant="ghost" icon="refresh" wire:click="$set('search','')">Réinitialiser</x-button>
                </x-slot:filters>
            </x-toolbar>

            <div class="overflow-x-auto">
                <table class="gb-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Libellé</th>
                            <th>Nœud RBM</th>
                            <th>Type</th>
                            <th class="num">Valeur de référence</th>
                            <th>Fréquence</th>
                            <th>Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($indicators as $indicator)
                            <tr wire:key="ind-{{ $indicator->id }}">
                                <td class="font-mono text-xs text-muted">{{ $indicator->code }}</td>
                                <td class="text-ink">{{ $indicator->label }}</td>
                                <td class="text-muted">{{ $indicator->rbmNode?->code ?? '—' }}</td>
                                <td>@if ($indicator->indicatorType)<x-badge variant="neutral">{{ $indicator->indicatorType->label }}</x-badge>@else<span class="text-muted-soft">—</span>@endif</td>
                                <td class="num tabular">{{ \App\Support\Format::money($indicator->baseline_value) }} <span class="text-muted">{{ $indicator->unit?->symbol }}</span></td>
                                <td class="capitalize text-muted">{{ $indicator->data_frequency ?? '—' }}</td>
                                <td><x-badge-statut :status="$indicator->status" /></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="p-0!">
                                    <x-empty-state icon="chart" title="Aucun indicateur"
                                        description="Aucun indicateur ne correspond à votre recherche pour l'exercice courant." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-slot:footer>
                <x-pagination :paginator="$indicators" label="indicateurs" />
            </x-slot:footer>
        </x-card>
    @endif
</div>
