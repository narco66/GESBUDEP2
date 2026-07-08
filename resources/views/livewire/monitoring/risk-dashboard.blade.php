<div>
    <x-page-header
        title="Tableau de bord des risques"
        :description="$exercise ? 'Exercice ' . $exercise->fiscal_year : 'Aucun exercice courant'"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Suivi, Rapprochement & Reporting'],
            ['label' => 'Risques'],
        ]"
    />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <a href="{{ route('suivi.anomalies') }}" class="focus-ring rounded-2xl">
            <x-stat-card label="Anomalies critiques" :value="$overview['anomalies_critical']" :color="$overview['anomalies_critical'] > 0 ? 'danger' : 'success'" icon="exclamation-triangle" />
        </a>
        <a href="{{ route('suivi.rapprochements') }}" class="focus-ring rounded-2xl">
            <x-stat-card label="Écarts non résolus" :value="$overview['differences_open']" :color="$overview['differences_open'] > 0 ? 'warning' : 'success'" icon="scale" />
        </a>
        <a href="{{ route('suivi.rapprochements') }}" class="focus-ring rounded-2xl">
            <x-stat-card label="Doubles paiements potentiels" :value="$overview['double_payments']" :color="$overview['double_payments'] > 0 ? 'danger' : 'success'" icon="banknotes" />
        </a>
        <a href="{{ route('suivi.anomalies') }}" class="focus-ring rounded-2xl">
            <x-stat-card label="Alertes actives" :value="$overview['alerts_active']" :color="$overview['alerts_active'] > 0 ? 'warning' : 'success'" icon="bell" />
        </a>
    </div>

    <div class="mb-6 grid gap-4 lg:grid-cols-2">
        <x-card title="Dossiers bloqués (> 30 jours)" accent>
            <div class="grid gap-3 sm:grid-cols-3 xl:grid-cols-5 text-center">
                @php($labels = ['needs_pending' => 'Besoins', 'commitments_pending' => 'Engagements', 'liquidations_pending' => 'Liquidations', 'orders_pending' => 'Ordonnancements', 'payments_pending' => 'Paiements'])
                @foreach ($labels as $key => $label)
                    <div>
                        <p class="text-2xl font-bold {{ $overview['overdue'][$key] > 0 ? 'text-danger-600' : '' }}">{{ $overview['overdue'][$key] }}</p>
                        <p class="text-xs text-muted">{{ $label }}</p>
                    </div>
                @endforeach
            </div>
        </x-card>

        <x-card title="Dépassements budgétaires" accent>
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-3xl font-bold {{ $overview['budget_overruns'] > 0 ? 'text-danger-600' : 'text-success-700' }}">{{ $overview['budget_overruns'] }}</p>
                    <p class="text-xs text-muted">Ligne(s) de crédit en dépassement</p>
                </div>
                <div class="text-right">
                    <p class="text-lg font-semibold">@money($overview['budget_overrun_amount'])</p>
                    <p class="text-xs text-muted">Montant du dépassement</p>
                </div>
            </div>
        </x-card>
    </div>

    <x-card title="Principaux risques ouverts" accent>
        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr><th>Nature</th><th>Référence</th><th>Gravité</th><th>Objet</th><th>Détecté le</th><th class="num">Traiter</th></tr>
                </thead>
                <tbody>
                    @forelse ($topRisks as $risk)
                        <tr>
                            <td>{{ $risk['kind'] }}</td>
                            <td class="font-mono text-xs">{{ $risk['reference'] }}</td>
                            <td><x-badge-statut :status="$risk['severity']" /></td>
                            <td class="text-muted">{{ \Illuminate\Support\Str::limit($risk['label'], 60) }}</td>
                            <td class="text-muted">{{ optional($risk['date'])->format('d/m/Y') ?? '—' }}</td>
                            <td class="num">
                                <a href="{{ route($risk['route']) }}" class="focus-ring inline-flex items-center gap-1 rounded-lg border border-border px-2 py-1 text-xs text-muted hover:bg-canvas hover:text-primary-700">
                                    <x-icon name="arrow-right" class="h-4 w-4" /> Ouvrir
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-0!"><x-empty-state icon="shield-check" title="Aucun risque ouvert" description="Aucune anomalie ni écart non résolu dans votre périmètre." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</div>
