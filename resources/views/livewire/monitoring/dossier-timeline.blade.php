<div>
    <x-page-header
        :title="'Dossier ' . $need->reference"
        :description="$need->subject"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Suivi', 'url' => route('suivi.dossiers')],
            ['label' => $need->reference],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow-left" :href="route('suivi.dossiers')">Retour</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat-card label="Étapes atteintes" :value="$summary['steps_reached'] . ' / 5'" color="primary" icon="check-circle" />
        <x-stat-card label="Montant estimé" :value="\App\Support\Format::montant($summary['estimated'])" color="neutral" icon="calculator" />
        <x-stat-card label="Engagé" :value="\App\Support\Format::montant($summary['committed'])" color="info" icon="lock-closed" />
        <x-stat-card label="Payé" :value="\App\Support\Format::montant($summary['paid'])" color="success" icon="banknotes" />
        <x-stat-card label="Anomalies ouvertes" :value="$summary['anomalies_open']" :color="$summary['anomalies_open'] > 0 ? 'danger' : 'success'" icon="exclamation-triangle" />
    </div>

    <x-card title="Chronologie de la chaîne de la dépense" accent>
        <ol class="relative space-y-1">
            @foreach ($timeline as $step)
                <li wire:key="step-{{ $step['key'] }}-{{ $step['model_id'] }}"
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-border/60 px-3 py-2.5"
                    style="margin-left: {{ $step['depth'] * 1.25 }}rem">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary-50 text-xs font-bold text-primary-700">{{ $loop->iteration }}</span>
                    <div class="min-w-40 grow">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wide text-muted-soft">{{ $step['label'] }}</span>
                            @if ($step['route'])
                                <a href="{{ route($step['route'][0], $step['route'][1]) }}" class="focus-ring rounded font-semibold text-primary-700 hover:underline">{{ $step['reference'] }}</a>
                            @else
                                <span class="font-semibold">{{ $step['reference'] }}</span>
                            @endif
                        </div>
                        <div class="text-xs text-muted">
                            {{ $step['date']?->format('d/m/Y') ?? '—' }}
                            @if ($step['actor']) · {{ $step['actor'] }} @endif
                            @if (! is_null($step['duration_days'])) · <span title="Durée depuis l'étape précédente">+{{ $step['duration_days'] }} j</span> @endif
                        </div>
                    </div>
                    <div class="text-right text-sm num">@money($step['amount'])</div>
                    <x-badge-statut :status="$step['status']" />
                    <div class="flex items-center gap-2 text-xs text-muted">
                        <span title="Pièces jointes (GED)"><x-icon name="paper-clip" class="inline h-3.5 w-3.5" /> {{ $step['documents_count'] }}</span>
                        @if ($step['anomalies_count'] > 0)
                            <span class="font-semibold text-danger-600" title="Anomalies ouvertes"><x-icon name="exclamation-triangle" class="inline h-3.5 w-3.5" /> {{ $step['anomalies_count'] }}</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </x-card>
</div>
