@php
    use App\Support\Format;
    // Dérivation présentationnelle (aucune logique métier) : taux par étape depuis les données réelles.
    $g = $split['global'];
    $rev = $g['revised'] > 0 ? $g['revised'] : 1;
    $stepLabels = ['Budget', 'Engagé', 'Liquidé', 'Payé'];
    $stepValues = [100, round($g['engaged'] / $rev * 100, 2), round($liquidated / $rev * 100, 2), round($g['paid'] / $rev * 100, 2)];
@endphp

<div>
    <x-page-header
        title="Tableau de bord"
        :description="$exercise ? 'Exercice budgétaire ' . $exercise->fiscal_year . ' — vue consolidée' : 'Aucun exercice courant sélectionné.'"
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Tableau de bord']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="refresh" wire:click="$refresh">Actualiser</x-button>
            @can('reports.view')
                <x-button variant="navy" icon="download" :href="route('reporting.index')">Exporter</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @unless ($exercise)
        <x-alert variant="warning" title="Aucun exercice courant">
            Sélectionnez ou créez un exercice budgétaire pour afficher les indicateurs.
        </x-alert>
    @else
        {{-- Budget consolidé : hors PAP · PAP · global --}}
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-muted">Budget consolidé {{ $exercise->fiscal_year }}</h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($budgetCards as $c)
                <x-stat-card :label="$c['label']" :value="Format::montant($c['value'])"
                    :sub="'FCFA · ' . $c['sub']" :color="$c['color']" :icon="$c['icon']" />
            @endforeach
        </div>

        {{-- Exécution budgétaire --}}
        <h2 class="mb-3 mt-6 text-sm font-semibold uppercase tracking-wide text-muted">Exécution budgétaire</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5">
            @foreach ($execCards as $c)
                <x-stat-card :label="$c['label']" :value="Format::montant($c['value'])"
                    :sub="'FCFA · ' . $c['sub']" :color="$c['color']" :icon="$c['icon']" />
            @endforeach
        </div>

        {{-- Taux d'exécution : hors PAP · PAP · global --}}
        <h2 class="mb-3 mt-6 text-sm font-semibold uppercase tracking-wide text-muted">Taux d'exécution budgétaire</h2>
        <div class="grid gap-4 sm:grid-cols-3">
            @foreach ($rateCards as $c)
                <x-stat-card :label="$c['label']" :value="Format::percent($c['value'], 2)"
                    :color="$c['color']" icon="chart" :progress="(float) $c['value']" />
            @endforeach
        </div>

        {{-- Graphiques + raccourcis --}}
        <div class="mt-6 grid gap-4 lg:grid-cols-3">
            <x-card title="Taux d'exécution par étape" accent class="lg:col-span-2">
                <x-chart type="bar"
                    :labels="$stepLabels"
                    :datasets="[['label' => 'Taux d\'exécution (%)', 'data' => $stepValues, '__mono' => true]]"
                    :options="['scales' => ['y' => ['max' => 100]]]"
                    :height="300" />
            </x-card>

            <x-card title="Accès rapides" accent>
                @php
                    $shortcuts = [
                        ['Nouvelle expression de besoin', 'document', 'depense.besoins'],
                        ['Nouvel engagement', 'briefcase', 'depense.engagements'],
                        ['Saisir une liquidation', 'clipboard', 'depense.liquidations'],
                        ['Effectuer un paiement', 'bank', 'depense.paiements'],
                        ['Rapport d\'exécution budgétaire', 'report', 'reporting.index'],
                    ];
                @endphp
                <nav class="space-y-1 text-sm">
                    @foreach ($shortcuts as [$label, $icon, $route])
                        @if (Route::has($route))
                            <a href="{{ route($route) }}" class="focus-ring flex items-center gap-3 rounded-lg px-2 py-2 text-primary-700 hover:bg-primary-50">
                                <x-icon :name="$icon" class="h-5 w-5 shrink-0 text-primary-600" />
                                <span class="flex-1 font-medium">{{ $label }}</span>
                                <x-icon name="chevron-right" class="h-4 w-4 text-muted-soft" />
                            </a>
                        @endif
                    @endforeach
                </nav>
            </x-card>
        </div>

        {{-- Répartition par source + évolution mensuelle --}}
        <div class="mt-6 grid gap-4 lg:grid-cols-3">
            <x-card title="Exécution par source de financement" accent>
                @if (!empty($bySource))
                    <x-chart type="doughnut"
                        :labels="array_column($bySource, 'source')"
                        :datasets="[['data' => array_map(fn ($s) => round($s['paid'], 0), $bySource)]]"
                        :height="260" />
                @else
                    <x-empty-state icon="wallet" title="Aucune exécution" description="Aucun paiement imputé à une source pour l'instant." />
                @endif
            </x-card>

            <x-card title="Évolution mensuelle de l'exécution" accent class="lg:col-span-2">
                @if (!empty($monthly['labels']))
                    <x-chart type="line"
                        :labels="$monthly['labels']"
                        :datasets="[
                            ['label' => 'Engagé', 'data' => $monthly['engaged']],
                            ['label' => 'Liquidé', 'data' => $monthly['liquidated']],
                            ['label' => 'Payé', 'data' => $monthly['paid'], 'fill' => true],
                        ]"
                        :height="260" />
                @else
                    <x-empty-state icon="chart" title="Pas encore de mouvements" description="Les montants engagés, liquidés et payés apparaîtront ici au fil de l'exercice." />
                @endif
            </x-card>
        </div>

        {{-- Alertes + documents récents --}}
        <div class="mt-6 grid gap-4 lg:grid-cols-2">
            <x-card title="Alertes & notifications" accent>
                @forelse ($alerts as $alert)
                    <a @if ($alert['route'] && Route::has($alert['route'])) href="{{ route($alert['route']) }}" @endif
                       class="focus-ring flex items-center gap-3 rounded-lg px-2 py-2.5 hover:bg-canvas">
                        <span @class([
                            'mt-0.5 h-2.5 w-2.5 shrink-0 rounded-full',
                            'bg-danger-600' => $alert['severity'] === 'danger',
                            'bg-warning-500' => $alert['severity'] === 'warning',
                            'bg-info-600' => $alert['severity'] === 'info',
                        ])></span>
                        <span class="flex-1 text-sm text-ink-soft"><span class="font-semibold text-ink">{{ $alert['count'] }}</span> {{ $alert['label'] }}</span>
                        <x-icon name="chevron-right" class="h-4 w-4 text-muted-soft" />
                    </a>
                @empty
                    <x-empty-state icon="check-circle" title="Tout est à jour" description="Aucun dossier en attente d'action." />
                @endforelse
            </x-card>

            <x-card title="Documents récents" accent>
                @forelse ($recentDocuments as $doc)
                    <div class="flex items-center gap-3 rounded-lg px-2 py-2.5">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-danger-50 text-danger-600">
                            <x-icon name="document" class="h-5 w-5" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-ink">{{ $doc['title'] }}</p>
                            <p class="truncate text-xs text-muted">{{ $doc['type'] ?? 'Document' }}@if ($doc['filename']) · {{ $doc['filename'] }}@endif</p>
                        </div>
                        @if ($doc['date'])<span class="shrink-0 text-xs text-muted-soft">{{ \App\Support\Format::dateFr($doc['date']) }}</span>@endif
                    </div>
                @empty
                    <x-empty-state icon="document" title="Aucun document récent" description="Les documents ajoutés à la GED apparaîtront ici." />
                @endforelse
            </x-card>
        </div>

        <div class="mt-6 flex flex-wrap gap-2">
            @can('dashboard.executive.view')
                <x-button variant="secondary" icon-trailing="arrow-right" :href="route('dashboard.executive')">Tableau de bord exécutif</x-button>
            @endcan
            <x-button variant="secondary" icon-trailing="arrow-right" :href="route('depense.overview')">Chaîne de la dépense</x-button>
            <x-button variant="secondary" icon-trailing="arrow-right" :href="route('suivi.performance')">Suivi performance</x-button>
        </div>
    @endunless
</div>
