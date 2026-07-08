<div>
    <x-page-header
        title="Chaîne de la dépense"
        description="Suivez le traitement des dépenses depuis l'expression de besoin jusqu'au paiement."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Chaîne de la dépense']]"
    >
        <x-slot:actions>
            @if ($exercise)
                <span class="hidden items-center gap-2 rounded-lg border border-border px-3 py-2 text-sm md:inline-flex">
                    <x-icon name="calendar" class="h-4 w-4 text-muted" />
                    <span class="font-medium text-ink">Exercice {{ $exercise->fiscal_year }}</span>
                </span>
            @endif
            <x-button variant="secondary" icon="refresh" wire:click="$refresh">Actualiser</x-button>
        </x-slot:actions>
    </x-page-header>

    @unless ($exercise)
        <x-alert variant="warning" title="Aucun exercice courant">Sélectionnez un exercice budgétaire pour afficher la chaîne de la dépense.</x-alert>
    @else
        {{-- Étapes de la chaîne --}}
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <x-chain-step-card number="01" label="Expression de besoins" :value="$needStats['total']"
                :sub="$needStats['submitted'] . ' en validation'" color="primary" icon="document" arrow
                />
            <x-chain-step-card number="02" label="Engagements" :value="$commitmentStats['total']"
                :sub="$commitmentStats['reserved'] . ' réservés · ' . $commitmentStats['approved'] . ' visés'" color="violet" icon="briefcase" arrow
                />
            <x-chain-step-card number="03" label="Liquidations" :value="$liquidationStats['total']"
                :sub="$liquidationStats['validated'] . ' validées'" color="teal" icon="clipboard" arrow
                />
            <x-chain-step-card number="04" label="Ordonnancements" :value="$paymentStats['orders']"
                :sub="$paymentStats['issued'] . ' émis · ' . $paymentStats['taken_charge'] . ' pris en charge'" color="warning" icon="document" arrow
                />
            <x-chain-step-card number="05" label="Paiements" :value="$paymentStats['paid']"
                :sub="\App\Support\Format::montant($paymentStats['paid_amount']) . ' · ' . $paymentStats['reconciled'] . ' rapprochés'" color="success" icon="bank"
                />
        </div>

        <div class="mt-6 grid gap-4 lg:grid-cols-3">
            {{-- Suivi par étape --}}
            <div class="lg:col-span-2">
                <x-card title="Suivi par étape" accent :padding="false">
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead>
                                <tr><th>Étape</th><th class="num">Total</th><th class="num">En cours</th><th class="num">Finalisés</th><th>Avancement</th></tr>
                            </thead>
                            <tbody>
                                @php
                                    $rows = [
                                        ['Expression de besoins', $needStats['total'], $needStats['submitted'], $needStats['approved'] + $needStats['transformed'], 'primary'],
                                        ['Engagements', $commitmentStats['total'], $commitmentStats['reserved'], $commitmentStats['approved'], 'violet'],
                                        ['Liquidations', $liquidationStats['total'], $liquidationStats['pending'], $liquidationStats['validated'], 'teal'],
                                        ['Paiements', $paymentStats['orders'], $paymentStats['issued'], $paymentStats['paid'], 'success'],
                                    ];
                                @endphp
                                @foreach ($rows as [$label, $total, $encours, $finalises, $color])
                                    <tr>
                                        <td class="font-medium text-ink">{{ $label }}</td>
                                        <td class="num">{{ $total }}</td>
                                        <td class="num text-warning-700">{{ $encours }}</td>
                                        <td class="num text-success-700">{{ $finalises }}</td>
                                        <td class="w-40"><x-progress :value="$total > 0 ? ($finalises / $total) * 100 : 0" :color="$color" showValue /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-card>
            </div>

            {{-- Accès rapides --}}
            <x-card title="Actions rapides" accent>
                @php
                    $actions = [
                        ['Nouvelle expression de besoin', 'document', 'depense.besoins'],
                        ['Nouvel engagement', 'briefcase', 'depense.engagements'],
                        ['Saisir une liquidation', 'clipboard', 'depense.liquidations'],
                        ['Ordonnancer', 'document', 'depense.ordonnancements'],
                        ['Effectuer un paiement', 'bank', 'depense.paiements'],
                    ];
                @endphp
                <nav class="space-y-1 text-sm">
                    @foreach ($actions as [$label, $icon, $route])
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

        {{-- Évolution mensuelle + alertes --}}
        <div class="mt-6 grid gap-4 lg:grid-cols-3">
            <x-card title="Évolution mensuelle des décaissements" accent class="lg:col-span-2">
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
                    <x-empty-state icon="chart" title="Pas encore de mouvements" description="Les décaissements de l'exercice apparaîtront ici." />
                @endif
            </x-card>

            <x-card title="Alertes & notifications" accent>
                @forelse ($alerts as $alert)
                    <a @if ($alert['route'] && Route::has($alert['route'])) href="{{ route($alert['route']) }}" @endif
                       class="focus-ring flex items-center gap-3 rounded-lg px-2 py-2.5 hover:bg-canvas">
                        <span @class([
                            'h-2.5 w-2.5 shrink-0 rounded-full',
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
        </div>
    @endunless
</div>
