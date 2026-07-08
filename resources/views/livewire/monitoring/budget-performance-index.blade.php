<div>
    <x-page-header
        title="Suivi budgétaire & performance"
        :description="$exercise ? 'Exercice ' . $exercise->fiscal_year : 'Aucun exercice courant'"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Suivi, Rapprochement & Reporting'],
            ['label' => 'Budgétaire & performance'],
        ]"
    />

    @php($tabs = ['budget' => 'Exécution budgétaire', 'pap' => 'PAP & performance', 'delays' => 'Délais'])
    <div class="mb-4 flex flex-wrap gap-1 border-b border-border">
        @foreach ($tabs as $key => $label)
            <button wire:click="$set('tab', '{{ $key }}')"
                @class(['focus-ring -mb-px rounded-t-lg px-3 py-2 text-sm font-medium', 'border-b-2 border-primary-600 text-primary-700' => $tab === $key, 'text-muted hover:text-ink' => $tab !== $key])>
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- EXÉCUTION BUDGÉTAIRE --}}
    @if ($tab === 'budget')
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Budget révisé" :value="\App\Support\Format::montant($situation['revised'])" color="primary" icon="database" />
            <x-stat-card label="Engagé" :value="\App\Support\Format::montant($situation['engaged'])" color="info" icon="lock-closed" />
            <x-stat-card label="Liquidé" :value="\App\Support\Format::montant($situation['liquidated'])" color="teal" icon="calculator" />
            <x-stat-card label="Payé" :value="\App\Support\Format::montant($situation['paid'])" color="success" icon="banknotes" />
        </div>

        <x-card title="Restes et taux de passage" accent>
            <div class="overflow-x-auto">
                <table class="gb-table">
                    <thead>
                        <tr><th>Étape</th><th class="num">Montant</th><th class="num">Reste à traiter</th><th class="num">Taux</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>Engagement</td><td class="num">@money($situation['engaged'])</td><td class="num">@money($situation['reste_a_engager'])</td><td class="num">{{ $situation['taux_engagement'] }} %</td></tr>
                        <tr><td>Liquidation</td><td class="num">@money($situation['liquidated'])</td><td class="num">@money($situation['reste_a_liquider'])</td><td class="num">{{ $situation['taux_liquidation'] }} %</td></tr>
                        <tr><td>Ordonnancement</td><td class="num">@money($situation['ordered'])</td><td class="num">@money($situation['reste_a_ordonnancer'])</td><td class="num">{{ $situation['taux_ordonnancement'] }} %</td></tr>
                        <tr><td>Paiement</td><td class="num">@money($situation['paid'])</td><td class="num">@money($situation['reste_a_payer'])</td><td class="num">{{ $situation['taux_paiement'] }} %</td></tr>
                        <tr class="font-semibold"><td>Exécution globale (payé / révisé)</td><td class="num">@money($situation['paid'])</td><td class="num">@money($situation['available'])</td><td class="num">{{ $situation['taux_execution'] }} %</td></tr>
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif

    {{-- PAP & PERFORMANCE --}}
    @if ($tab === 'pap')
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Coût prévu (PAP)" :value="\App\Support\Format::montant($papExecution['planned_cost'])" color="primary" icon="briefcase" />
            <x-stat-card label="Coût réalisé" :value="\App\Support\Format::montant($papExecution['actual_cost'])" color="info" icon="calculator" />
            <x-stat-card label="Taux d'exécution financière" :value="$papExecution['financial_rate'] . ' %'" color="teal" icon="chart" />
            <x-stat-card label="Taux d'exécution physique" :value="is_null($papExecution['physical_rate']) ? '—' : $papExecution['physical_rate'] . ' %'" color="success" icon="check-circle" />
        </div>

        <x-card title="Indicateurs — réalisé / cible" accent class="mb-4">
            <div class="overflow-x-auto">
                <table class="gb-table">
                    <thead>
                        <tr><th>Code</th><th>Indicateur</th><th class="num">Référence</th><th class="num">Cible</th><th class="num">Réalisé</th><th class="num">Taux</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($indicators as $ind)
                            <tr wire:key="ind-{{ $ind['id'] }}">
                                <td class="font-mono text-xs">{{ $ind['code'] }}</td>
                                <td>{{ $ind['label'] }}</td>
                                <td class="num text-muted">{{ $ind['baseline'] ?? '—' }}</td>
                                <td class="num">{{ $ind['target'] ?? '—' }}</td>
                                <td class="num">{{ $ind['actual'] ?? '—' }}</td>
                                <td class="num">{{ is_null($ind['rate']) ? '—' : $ind['rate'] . ' %' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-4 text-center text-muted">Aucun indicateur.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Incohérences physique / financière" accent>
            @forelse ($incoherences as $issue)
                <div class="flex items-center justify-between border-b border-border py-2 text-sm">
                    <span>{{ $issue['label'] }} — <span class="text-muted">{{ $issue['detail'] }}</span></span>
                    <x-badge-statut :status="$issue['severity']" />
                </div>
            @empty
                <p class="text-sm text-success-700">Aucune incohérence détectée.</p>
            @endforelse
        </x-card>
    @endif

    {{-- DÉLAIS --}}
    @if ($tab === 'delays')
        <x-card title="Délais moyens par étape (jours)" accent class="mb-4">
            <div class="overflow-x-auto">
                <table class="gb-table">
                    <thead>
                        <tr><th>Étape</th><th class="num">Délai moyen</th><th class="num">Dossiers mesurés</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($delays as $delay)
                            <tr>
                                <td>{{ $delay['label'] }}</td>
                                <td class="num">{{ is_null($delay['avg_days']) ? '—' : $delay['avg_days'] . ' j' }}</td>
                                <td class="num text-muted">{{ $delay['count'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Dossiers en dépassement (> 30 jours)" accent>
            <div class="grid gap-4 sm:grid-cols-3 xl:grid-cols-5 text-center">
                <div><p class="text-2xl font-bold {{ $overdue['needs_pending'] ? 'text-danger-600' : '' }}">{{ $overdue['needs_pending'] }}</p><p class="text-xs text-muted">Besoins en attente</p></div>
                <div><p class="text-2xl font-bold {{ $overdue['commitments_pending'] ? 'text-danger-600' : '' }}">{{ $overdue['commitments_pending'] }}</p><p class="text-xs text-muted">Engagements</p></div>
                <div><p class="text-2xl font-bold {{ $overdue['liquidations_pending'] ? 'text-danger-600' : '' }}">{{ $overdue['liquidations_pending'] }}</p><p class="text-xs text-muted">Liquidations</p></div>
                <div><p class="text-2xl font-bold {{ $overdue['orders_pending'] ? 'text-danger-600' : '' }}">{{ $overdue['orders_pending'] }}</p><p class="text-xs text-muted">Ordonnancements</p></div>
                <div><p class="text-2xl font-bold {{ $overdue['payments_pending'] ? 'text-danger-600' : '' }}">{{ $overdue['payments_pending'] }}</p><p class="text-xs text-muted">Paiements</p></div>
            </div>
        </x-card>
    @endif
</div>
