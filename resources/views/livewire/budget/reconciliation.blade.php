@php use App\Support\Format; @endphp
<div>
    <x-page-header
        title="Réconciliation budgétaire"
        description="Rapprochement du budget par nature et des programmes du Plan Annuel de Performance avec le total des dépenses adopté."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Budget'], ['label' => 'Réconciliation']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="database" :href="route('budget.lines')">Budget par nature</x-button>
            @can('budget.manage')
                <x-button variant="secondary" icon="download" :href="route('budget.export.csv')">Export CSV</x-button>
                <x-button icon="report" :href="route('budget.export.pdf')">Export PDF</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    {{-- Équation de réconciliation --}}
    <div class="mb-6 grid gap-4 md:grid-cols-3">
        <x-stat-card label="Budget par nature" :value="Format::montant($natureTotal)"
            :sub="$lineCount . ' lignes — hors PAP'" color="primary" icon="database" />
        <x-stat-card label="Programmes et projets (PAP)" :value="Format::montant($papProgrammes)"
            sub="Plan Annuel de Performance" color="teal" icon="briefcase" />
        <x-stat-card label="Total des dépenses 2026" :value="Format::montant($totalExpenses)"
            sub="Budget adopté" color="success" icon="bank" />
    </div>

    {{-- Indicateur de cohérence --}}
    @if ($coherent)
        <x-alert variant="success" title="Réconciliation cohérente" class="mb-6">
            {{ Format::montant($natureTotal) }} (par nature) + {{ Format::montant($papProgrammes) }} (PAP)
            = {{ Format::montant($totalExpenses) }}, conforme au total des dépenses du budget adopté.
        </x-alert>
    @else
        <x-alert variant="danger" title="Écart de réconciliation" class="mb-6">
            La somme calculée ({{ Format::montant($natureTotal + $papProgrammes) }}) diffère du total adopté
            ({{ Format::montant($totalExpenses) }}) de {{ Format::montant(abs($gap)) }}.
            Vérifiez l'import du budget par nature ou l'enveloppe PAP de référence.
        </x-alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-5">
        {{-- Détail du budget par nature --}}
        <x-card title="Détail du budget par nature" :padding="false" class="lg:col-span-3">
            <div class="overflow-x-auto">
                <table class="gb-table">
                    <thead>
                        <tr>
                            <th>Composante</th>
                            <th class="num">Montant</th>
                            <th class="w-28 num">Part / nature</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($categories as $key => $cat)
                            <tr wire:key="cat-{{ $key }}">
                                <td>
                                    <p class="font-medium text-ink">{{ $cat['label'] }}</p>
                                    <p class="text-xs text-muted">{{ $cat['sub'] }}</p>
                                </td>
                                <td class="num tabular font-medium text-ink">@montant($cat['amount'])</td>
                                <td class="num tabular text-muted">
                                    {{ $natureTotal > 0 ? Format::percent($cat['amount'] / $natureTotal * 100, 1) : '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-border font-semibold">
                            <td class="text-ink">Sous-total budget par nature</td>
                            <td class="num tabular text-primary-700">@montant($natureTotal)</td>
                            <td class="num text-muted">100 %</td>
                        </tr>
                        <tr>
                            <td class="text-ink">Programmes et projets (PAP)</td>
                            <td class="num tabular text-teal-700">@montant($papProgrammes)</td>
                            <td class="num text-muted">—</td>
                        </tr>
                        <tr class="border-t-2 border-navy/20 bg-canvas text-base font-bold">
                            <td class="text-navy">Total des dépenses 2026</td>
                            <td class="num tabular text-success-700">@montant($totalExpenses)</td>
                            <td class="num text-muted">—</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-card>

        {{-- Répartition graphique --}}
        <div class="space-y-6 lg:col-span-2">
            <x-card title="Nature / PAP dans le total">
                <x-chart type="doughnut"
                    :labels="['Budget par nature', 'Programmes PAP']"
                    :datasets="[['data' => [round($natureTotal, 0), round($papProgrammes, 0)]]]"
                    :height="220" />
            </x-card>

            <x-card title="Composantes du budget par nature">
                <x-chart type="doughnut"
                    :labels="array_values(array_map(fn ($c) => $c['label'], $categories))"
                    :datasets="[['data' => array_values(array_map(fn ($c) => round($c['amount'], 0), $categories))]]"
                    :height="240" />
            </x-card>
        </div>
    </div>

    <p class="mt-4 text-xs text-muted">
        Montants (hors PAP et PAP) calculés en temps réel depuis les lignes budgétaires de la version courante.
        @if ($source) Référence de contrôle : {{ $source }}.@endif
    </p>
</div>
