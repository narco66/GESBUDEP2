@php
    // Aplatissement de l'arbre RBM fourni par le contrôleur (impacts → effets → produits → activités).
    $rows = [];
    $walk = function ($nodes, $depth) use (&$walk, &$rows) {
        foreach ($nodes as $n) {
            $rows[] = ['node' => $n, 'depth' => $depth];
            $children = $n->children ?? collect();
            if ($children->isNotEmpty()) {
                $walk($children, $depth + 1);
            }
        }
    };
    $walk($frameworks, 0);

    $levelNames = ['Impact', 'Effet', 'Produit', 'Activité'];
    $levelVariant = ['primary', 'success', 'violet', 'warning'];
    $levelDot = ['bg-primary-600', 'bg-success-600', 'bg-violet-600', 'bg-warning-500'];

    // Statistiques dérivées des données du contrôleur.
    $countByDepth = collect($rows)->countBy('depth');
    $totalIndicators = $frameworks->sum(fn ($f) => $f->relationLoaded('indicators') ? $f->indicators->count() : 0);
@endphp

<div>
    <x-page-header
        title="Cadres logiques"
        description="Vue consolidée du cadre RBM (gestion axée sur les résultats) par impact stratégique."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Planification & Performance'],
            ['label' => 'Cadres logiques'],
        ]"
    />

    @if (! $rbmVersion)
        <x-card :padding="false">
            <x-empty-state icon="flow" title="Aucun cadre logique approuvé"
                description="Aucun cadre RBM approuvé n'est disponible pour l'exercice courant." />
        </x-card>
    @else
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Impacts" :value="$countByDepth->get(0, 0)" sub="Résultats de haut niveau" color="primary" icon="star" />
            <x-stat-card label="Effets attendus" :value="$countByDepth->get(1, 0)" sub="Outcomes" color="success" icon="flow" />
            <x-stat-card label="Produits & activités" :value="$countByDepth->get(2, 0) + $countByDepth->get(3, 0)" sub="Outputs / activités" color="violet" icon="clipboard" />
            <x-stat-card label="Indicateurs rattachés" :value="$totalIndicators" sub="Aux impacts" color="teal" icon="chart" />
        </div>

        <x-card :padding="false">
            <x-toolbar>
                <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher un élément (code, libellé)…" />
                <x-slot:filters>
                    <x-badge variant="neutral">Version RBM v{{ $rbmVersion->version_no }}</x-badge>
                    <x-button variant="ghost" icon="refresh" wire:click="$set('search','')">Réinitialiser</x-button>
                </x-slot:filters>
            </x-toolbar>

            <div class="overflow-x-auto">
                <table class="gb-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Libellé</th>
                            <th>Niveau</th>
                            <th class="num">Indicateurs</th>
                            <th>Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @php
                                $node = $row['node'];
                                $depth = $row['depth'];
                                $indCount = $node->relationLoaded('indicators') ? $node->indicators->count() : null;
                                $lvlLabel = $node->nodeType?->label ?? ($levelNames[$depth] ?? 'Niveau');
                                $lvlVariant = $levelVariant[$depth] ?? 'neutral';
                                $dotClass = $levelDot[$depth] ?? 'bg-muted-soft';
                            @endphp
                            <tr wire:key="lf-{{ $node->id }}">
                                <td class="font-mono text-xs text-muted">{{ $node->code }}</td>
                                <td>
                                    <span style="padding-left: {{ $depth * 20 }}px" class="flex items-center gap-2">
                                        <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dotClass }}" aria-hidden="true"></span>
                                        <span class="{{ $depth === 0 ? 'font-semibold text-ink' : 'text-ink-soft' }}">{{ $node->label }}</span>
                                    </span>
                                </td>
                                <td><x-badge :variant="$lvlVariant">{{ $lvlLabel }}</x-badge></td>
                                <td class="num tabular text-muted">{{ $indCount ?? '—' }}</td>
                                <td>@if ($node->status)<x-badge-statut :status="$node->status" />@else<span class="text-muted-soft">—</span>@endif</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-0!">
                                    <x-empty-state icon="search" title="Aucun élément trouvé"
                                        description="Aucun élément du cadre logique ne correspond à votre recherche." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif
</div>
