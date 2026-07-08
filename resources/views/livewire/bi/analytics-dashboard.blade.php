@php
    use App\Support\Format;

    $totals = $summary['totals'] ?? ['revised' => 0, 'engaged' => 0, 'paid' => 0, 'available' => 0];
    $revised = (float) ($totals['revised'] ?? 0);
    $rate = fn ($p) => $revised > 0 ? round(((float) $p / $revised) * 100, 1) : 0;

    $monthly = $summary['monthly_payments'] ?? [];
    $partners = $summary['top_partners'] ?? [];
    $sources = $summary['by_funding_source'] ?? [];
    $bottlenecks = $summary['bottlenecks'] ?? [];
@endphp

<div>
    <x-page-header
        title="Synthèse exécutive (BI)"
        :description="$exercise ? 'Tendances, partenaires et goulots d\'étranglement — exercice ' . $exercise->fiscal_year : 'Aucun exercice courant.'"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Analytique BI'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="refresh" wire:click="$refresh">Actualiser</x-button>
        </x-slot:actions>
    </x-page-header>

    @if (! $exercise || ! $summary)
        <x-alert variant="warning" title="Aucun exercice courant">
            Sélectionnez un exercice budgétaire pour afficher la synthèse analytique.
        </x-alert>
    @else
        {{-- Indicateurs consolidés --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Budget révisé" :value="Format::money($revised)" sub="FCFA" color="primary" icon="bank" />
            <x-stat-card label="Total engagé" :value="Format::money($totals['engaged'] ?? 0)" :sub="$rate($totals['engaged'] ?? 0) . ' % du budget'" color="violet" icon="briefcase" />
            <x-stat-card label="Total payé" :value="Format::money($totals['paid'] ?? 0)" :sub="$rate($totals['paid'] ?? 0) . ' % du budget'" color="teal" icon="check-circle" />
            <x-stat-card label="Crédits disponibles" :value="Format::money($totals['available'] ?? 0)" :sub="$rate($totals['available'] ?? 0) . ' % du budget'" color="success" icon="wallet" />
        </div>

        <div class="mt-6 grid gap-4 lg:grid-cols-3">
            {{-- Tendance mensuelle des paiements --}}
            <x-card title="Tendance mensuelle des paiements" accent class="lg:col-span-2">
                @if (! empty($monthly))
                    <x-chart type="line"
                        :labels="array_column($monthly, 'label')"
                        :datasets="[['label' => 'Montant payé (FCFA)', 'data' => array_map(fn ($m) => round($m['amount'], 0), $monthly), 'fill' => true]]"
                        :height="280" />
                @else
                    <x-empty-state icon="chart" title="Aucun paiement enregistré"
                        description="Les décaissements apparaîtront ici au fil de l'exercice." />
                @endif
            </x-card>

            {{-- Exécution par source de financement (répartition payé) --}}
            <x-card title="Exécution par source de financement" accent>
                @if (! empty($sources))
                    <x-chart type="doughnut"
                        :labels="array_column($sources, 'source')"
                        :datasets="[['data' => array_map(fn ($s) => round($s['paid'], 0), $sources)]]"
                        :height="280" />
                @else
                    <x-empty-state icon="chart" title="Aucune source de financement"
                        description="Le budget de l'exercice n'a pas encore de lignes exécutées." />
                @endif
            </x-card>
        </div>

        <div class="mt-6 grid gap-4 lg:grid-cols-2">
            {{-- Top partenaires (engagements visés) --}}
            <x-card title="Top partenaires (engagements visés)" accent>
                @if (! empty($partners))
                    <x-chart type="bar"
                        :labels="array_column($partners, 'partner')"
                        :datasets="[['label' => 'Montant engagé (FCFA)', 'data' => array_map(fn ($p) => round($p['amount'], 0), $partners), '__mono' => true]]"
                        :options="['indexAxis' => 'y']"
                        :height="280" />
                @else
                    <x-empty-state icon="chart" title="Aucun partenaire"
                        description="Aucun engagement visé n'est encore rattaché à un tiers." />
                @endif
            </x-card>

            {{-- Détail par source de financement --}}
            <x-card title="Détail par source de financement" accent :padding="false">
                @if (! empty($sources))
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead>
                                <tr>
                                    <th>Source</th>
                                    <th class="num">Révisé</th>
                                    <th class="num">Payé</th>
                                    <th class="w-40">Taux</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($sources as $s)
                                    <tr>
                                        <td class="font-medium text-ink">{{ $s['source'] }}</td>
                                        <td class="num">{{ Format::money($s['revised']) }}</td>
                                        <td class="num">{{ Format::money($s['paid']) }}</td>
                                        <td><x-progress :value="$s['rate']" color="teal" showValue /></td>
                                    </tr>
                                @endforeach
                                <tr class="total-row">
                                    <td>TOTAL</td>
                                    <td class="num">{{ Format::money(collect($sources)->sum('revised')) }}</td>
                                    <td class="num">{{ Format::money(collect($sources)->sum('paid')) }}</td>
                                    <td class="num">{{ Format::percent(collect($sources)->sum('revised') > 0 ? (collect($sources)->sum('paid') / collect($sources)->sum('revised')) * 100 : 0, 1) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-empty-state icon="chart" title="Aucune donnée"
                        description="Le budget de l'exercice n'a pas encore de lignes exécutées." />
                @endif
            </x-card>
        </div>

        {{-- Goulots d'étranglement du workflow --}}
        <div class="mt-6">
            <x-card title="Goulots d'étranglement (instances actives)" accent :padding="false">
                @if (! empty($bottlenecks))
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead>
                                <tr>
                                    <th>Workflow</th>
                                    <th>Entité</th>
                                    <th>Étape</th>
                                    <th class="num">Jours en attente</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($bottlenecks as $b)
                                    <tr>
                                        <td class="font-medium text-ink">{{ $b['workflow'] }}</td>
                                        <td class="tabular text-xs text-muted">{{ $b['entity'] }}</td>
                                        <td class="text-muted">{{ $b['step'] }}</td>
                                        <td class="num">
                                            @if ($b['days_pending'] > 7)
                                                <x-badge variant="danger">{{ $b['days_pending'] }} j</x-badge>
                                            @else
                                                <x-badge variant="neutral">{{ $b['days_pending'] }} j</x-badge>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-empty-state icon="check-circle" title="Aucun goulot détecté"
                        description="Aucune instance de workflow active n'est en attente." />
                @endif
            </x-card>
        </div>
    @endif
</div>
