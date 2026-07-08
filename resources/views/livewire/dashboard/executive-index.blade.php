@php
    use App\Support\Format;
    $revised = (float) $totals['revised'];
    $engaged = (float) $totals['engaged'];
    $paid = (float) $totals['paid'];
    $available = (float) $totals['available'];
    $rate = fn ($p) => $revised > 0 ? round(($p / $revised) * 100, 1) : 0;
    $structTotal = ['revised' => $byStructure->sum('revised'), 'engaged' => $byStructure->sum('engaged'), 'paid' => $byStructure->sum('paid')];
@endphp

<div>
    <x-page-header
        title="Tableau de bord exécutif"
        :description="$exercise ? 'Exercice budgétaire ' . $exercise->fiscal_year . ' — vue consolidée tous départements' : 'Aucun exercice courant.'"
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Tableau de bord exécutif']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="refresh" wire:click="$refresh">Actualiser</x-button>
            @can('reports.view')
                <x-button variant="navy" icon="download" :href="route('reporting.index')">Exporter</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @unless ($exercise)
        <x-alert variant="warning" title="Aucun exercice courant">Sélectionnez un exercice budgétaire pour afficher le tableau de bord exécutif.</x-alert>
    @else
        {{-- Indicateurs clés --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
            <x-stat-card label="Budget révisé total" :value="Format::money($revised)" sub="FCFA" color="primary" icon="bank" />
            <x-stat-card label="Crédits disponibles" :value="Format::money($available)" :sub="$rate($available) . ' % du budget'" color="success" icon="wallet" />
            <x-stat-card label="Total engagé" :value="Format::money($engaged)" :sub="$rate($engaged) . ' % du budget'" color="violet" icon="briefcase" />
            <x-stat-card label="Total liquidé" :value="Format::money($liquidated)" :sub="$rate($liquidated) . ' % du budget'" color="warning" icon="clipboard" />
            <x-stat-card label="Total payé" :value="Format::money($paid)" :sub="$rate($paid) . ' % du budget'" color="teal" icon="check-circle" />
            <x-stat-card label="Taux d'exécution" :value="$rate($paid) . ' %'" sub="Payé / budget révisé" color="teal" icon="chart" :progress="$rate($paid)" />
        </div>

        {{-- Exécution --}}
        <div class="mt-6 grid gap-4 lg:grid-cols-3">
            <x-card title="Exécution budgétaire par étape" accent class="lg:col-span-2">
                <x-chart type="bar"
                    :labels="['Budget révisé', 'Engagé', 'Liquidé', 'Payé']"
                    :datasets="[['label' => 'Montant (FCFA)', 'data' => [$revised, $engaged, (float) $liquidated, $paid], '__mono' => true]]"
                    :height="300" />
            </x-card>

            <x-card title="Taux d'exécution" accent>
                <div class="space-y-5 py-2">
                    @foreach ([['Engagé', $rate($engaged), 'violet'], ['Liquidé', $rate($liquidated), 'warning'], ['Payé', $rate($paid), 'teal'], ['Disponible', $rate($available), 'success']] as [$lab, $val, $col])
                        <div>
                            <div class="mb-1 flex items-center justify-between text-sm">
                                <span class="font-medium text-ink">{{ $lab }}</span>
                                <span class="tabular text-muted">{{ Format::percent($val, 1) }}</span>
                            </div>
                            <x-progress :value="$val" :color="$col" size="md" />
                        </div>
                    @endforeach
                </div>
            </x-card>
        </div>

        {{-- Exécution par département --}}
        <div class="mt-6">
            <x-card title="Exécution par département (résumé)" accent :padding="false">
                @if ($byStructure->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead>
                                <tr>
                                    <th>Structure</th>
                                    <th class="num">Budget révisé</th>
                                    <th class="num">Engagé</th>
                                    <th class="num">Payé</th>
                                    <th class="w-48">Taux d'exécution</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($byStructure as $s)
                                    <tr>
                                        <td class="font-medium text-ink">{{ $s['label'] }}</td>
                                        <td class="num">{{ Format::money($s['revised']) }}</td>
                                        <td class="num">{{ Format::money($s['engaged']) }}</td>
                                        <td class="num">{{ Format::money($s['paid']) }}</td>
                                        <td><x-progress :value="$s['revised'] > 0 ? ($s['paid'] / $s['revised']) * 100 : 0" color="teal" showValue /></td>
                                    </tr>
                                @endforeach
                                <tr class="total-row">
                                    <td>TOTAL COMMISSION</td>
                                    <td class="num">{{ Format::money($structTotal['revised']) }}</td>
                                    <td class="num">{{ Format::money($structTotal['engaged']) }}</td>
                                    <td class="num">{{ Format::money($structTotal['paid']) }}</td>
                                    <td class="num">{{ Format::percent($structTotal['revised'] > 0 ? ($structTotal['paid'] / $structTotal['revised']) * 100 : 0, 1) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-empty-state icon="chart" title="Aucune donnée d'exécution" description="Le budget de l'exercice n'a pas encore de lignes exécutées." />
                @endif
            </x-card>
        </div>

        {{-- Répartition par pilier + évolution mensuelle --}}
        <div class="mt-6 grid gap-4 lg:grid-cols-3">
            <x-card title="Répartition par pilier stratégique" accent>
                @if (!empty($byPillar))
                    <x-chart type="doughnut"
                        :labels="array_column($byPillar, 'pillar')"
                        :datasets="[['data' => array_map(fn ($p) => round($p['engaged'], 0), $byPillar)]]"
                        :height="260" />
                @else
                    <x-empty-state icon="chart" title="Aucun rattachement PAP" description="Les engagements ne sont pas encore rattachés à un pilier stratégique." />
                @endif
            </x-card>

            <x-card title="Évolution mensuelle des décaissements" accent class="lg:col-span-2">
                @if (!empty($monthly['labels']))
                    <x-chart type="bar"
                        :labels="$monthly['labels']"
                        :datasets="[
                            ['label' => 'Engagé', 'data' => $monthly['engaged']],
                            ['label' => 'Liquidé', 'data' => $monthly['liquidated']],
                            ['label' => 'Payé', 'data' => $monthly['paid']],
                        ]"
                        :height="260" />
                @else
                    <x-empty-state icon="chart" title="Pas encore de mouvements" description="Les décaissements apparaîtront ici au fil de l'exercice." />
                @endif
            </x-card>
        </div>

        {{-- Activités en retard --}}
        <div class="mt-6">
            <x-card title="Activités en retard" accent :padding="false">
                @if (!empty($lateActivities))
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead><tr><th>Code</th><th>Activité</th><th>Échéance</th><th class="num">Retard</th></tr></thead>
                            <tbody>
                                @foreach ($lateActivities as $act)
                                    <tr>
                                        <td class="font-semibold text-primary-700">{{ $act['code'] }}</td>
                                        <td class="text-ink">{{ $act['label'] }}</td>
                                        <td class="text-muted">{{ \App\Support\Format::dateFr($act['end_date']) }}</td>
                                        <td class="num"><x-badge variant="danger">{{ $act['days_late'] }} jours</x-badge></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-empty-state icon="check-circle" title="Aucune activité en retard" description="Toutes les activités planifiées sont dans les délais." />
                @endif
            </x-card>
        </div>

        {{-- Pipeline --}}
        @if (!empty($pipeline))
            <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @php $pipeIcons = ['document', 'briefcase', 'clipboard', 'bank']; $pipeColors = ['primary', 'violet', 'teal', 'success']; @endphp
                @foreach ($pipeline as $i => $step)
                    <x-stat-card
                        :label="$step['label']"
                        :value="$step['count']"
                        :sub="isset($step['amount']) ? Format::montant($step['amount']) : null"
                        :color="$pipeColors[$i] ?? 'primary'"
                        :icon="$pipeIcons[$i] ?? 'chart'"
                        variant="square" />
                @endforeach
            </div>
        @endif
    @endunless
</div>
