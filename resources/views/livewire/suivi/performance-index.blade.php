@php use App\Support\Format; @endphp

<div>
    <x-page-header
        title="Suivi budgétaire & performance"
        description="Corrélation PAP, indicateurs et exécution budgétaire — planifié vs réalisé."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Suivi performance']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="refresh" wire:click="$refresh">Actualiser</x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <x-alert variant="success" class="mb-6" dismissible>{{ session('success') }}</x-alert>
    @endif

    @unless ($exercise)
        <x-alert variant="warning" title="Aucun exercice courant">
            Sélectionnez un exercice budgétaire pour afficher le suivi de performance.
        </x-alert>
    @else
        {{-- Indicateurs clés --}}
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="Coût PAP planifié" :value="Format::money($totalPlanned)" sub="FCFA" color="primary" icon="clipboard" />
            <x-stat-card label="Coût PAP réalisé" :value="Format::money($totalActual)" sub="FCFA" color="success" icon="wallet" />
            <x-stat-card label="Écart PAP" :value="Format::money($variance)" sub="FCFA" :color="$variance < 0 ? 'danger' : 'teal'" icon="chart" />
            <x-stat-card label="Indicateurs actifs" :value="$indicators->count()" sub="Suivis cet exercice" color="violet" icon="star" />
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            {{-- Activités PAP : planifié vs réalisé --}}
            <x-card title="Activités PAP — planifié vs réalisé" accent :padding="false">
                <div class="overflow-x-auto">
                    <table class="gb-table">
                        <thead>
                            <tr>
                                <th>Activité</th>
                                <th class="num">Planifié</th>
                                <th class="num">Réalisé</th>
                                <th class="num">Écart</th>
                                @can('performance.manage')<th class="num">Action</th>@endcan
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($papItems as $item)
                                @php $actual = (float) ($item->actual_cost ?? 0); $planned = (float) $item->planned_cost; $gap = $planned - $actual; @endphp
                                <tr wire:key="pap-{{ $item->id }}">
                                    <td class="text-ink">
                                        <span class="font-semibold text-primary-700">{{ $item->rbmNode?->code }}</span>
                                        <span class="block text-xs text-muted">{{ Str::limit($item->rbmNode?->label, 40) }}</span>
                                    </td>
                                    <td class="num">{{ Format::money($planned) }}</td>
                                    <td class="num">{{ $item->actual_cost !== null ? Format::money($actual) : '—' }}</td>
                                    <td class="num {{ $item->actual_cost !== null && $gap < 0 ? 'text-danger-600' : 'text-success-600' }}">
                                        {{ $item->actual_cost !== null ? Format::money($gap) : '—' }}
                                    </td>
                                    @can('performance.manage')
                                        <td class="num">
                                            @if ($editingPapId === $item->id)
                                                <div class="flex items-center justify-end gap-1.5">
                                                    <input wire:model="papActualCost" type="number" class="gb-input h-8 w-28 text-right text-xs" aria-label="Coût réalisé" />
                                                    <x-button size="sm" icon="check" wire:click="savePapActual('{{ $item->id }}')">OK</x-button>
                                                </div>
                                            @else
                                                <button type="button" wire:click="editPap('{{ $item->id }}', '{{ $actual }}')"
                                                        class="focus-ring inline-flex items-center gap-1 rounded-lg border border-border px-2 py-1 text-xs font-medium text-muted hover:bg-canvas hover:text-primary-700"
                                                        aria-label="Saisir le coût réalisé">
                                                    <x-icon name="pencil" class="h-3.5 w-3.5" /> Saisir
                                                </button>
                                            @endif
                                        </td>
                                    @endcan
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ auth()->user()?->can('performance.manage') ? 5 : 4 }}" class="p-0!">
                                        <x-empty-state icon="clipboard" title="Aucune activité PAP" description="Aucune activité approuvée n'est disponible pour cet exercice." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>

            {{-- Indicateurs : référence vs réalisé --}}
            <x-card title="Indicateurs — référence vs réalisé" accent :padding="false">
                <div class="overflow-x-auto">
                    <table class="gb-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th class="num">Référence</th>
                                <th class="num">Dernière réalisation</th>
                                <th class="num">Écart</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($indicators as $ind)
                                @php $latest = $ind->values->first(); $actual = $latest ? (float) $latest->actual_value : null; @endphp
                                <tr wire:key="ind-{{ $ind->id }}">
                                    <td class="text-ink">
                                        <span class="font-mono text-xs font-semibold text-primary-700">{{ $ind->code }}</span>
                                        <span class="block text-xs text-muted">{{ Str::limit($ind->label, 38) }}</span>
                                    </td>
                                    <td class="num">{{ $ind->baseline_value }} {{ $ind->unit?->symbol }}</td>
                                    <td class="num">
                                        @if ($actual !== null)
                                            {{ $actual }} {{ $ind->unit?->symbol }}
                                            <span class="block text-[11px] text-muted-soft">{{ $latest->recorded_at ? Format::dateFr($latest->recorded_at) : '' }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="num">
                                        @if ($actual !== null)
                                            {{ round($actual - (float) $ind->baseline_value, 2) }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="p-0!">
                                        <x-empty-state icon="star" title="Aucun indicateur" description="Aucun indicateur n'est rattaché à la version RBM approuvée." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @can('performance.manage')
                    <x-slot:footer>
                        <p class="mb-3 text-[13px] font-semibold uppercase tracking-wide text-primary-900">Enregistrer une réalisation</p>
                        <div class="grid gap-3 sm:grid-cols-4">
                            <div class="sm:col-span-2">
                                <x-form.select label="Indicateur" name="selectedIndicatorId" wire:model="selectedIndicatorId" placeholder="— Indicateur —">
                                    @foreach ($indicators as $ind)
                                        <option value="{{ $ind->id }}">{{ $ind->code }}</option>
                                    @endforeach
                                </x-form.select>
                            </div>
                            <x-form.input label="Valeur" name="actualValue" type="number" step="0.01" wire:model="actualValue" placeholder="0,00" />
                            <x-form.date label="Date" name="recordedAt" wire:model="recordedAt" />
                        </div>
                        <div class="mt-3 flex justify-end">
                            <x-button icon="check" wire:click="recordIndicatorValue">Enregistrer</x-button>
                        </div>
                    </x-slot:footer>
                @endcan
            </x-card>
        </div>

        {{-- Comparaison globale planifié vs réalisé (série réelle) --}}
        @if ($papItems->isNotEmpty())
            <div class="mt-6">
                <x-card title="Synthèse PAP — planifié vs réalisé" accent>
                    <x-chart type="bar"
                        :labels="['Coût PAP']"
                        :datasets="[
                            ['label' => 'Planifié', 'data' => [(float) $totalPlanned]],
                            ['label' => 'Réalisé', 'data' => [(float) $totalActual]],
                        ]"
                        :height="260" />
                </x-card>
            </div>
        @endif

        {{-- Exécution budgétaire par ligne --}}
        <div class="mt-6">
            <x-card title="Exécution budgétaire par ligne" accent :padding="false">
                <div class="overflow-x-auto">
                    <table class="gb-table">
                        <thead>
                            <tr>
                                <th>Ligne</th>
                                <th>PAP</th>
                                <th class="num">Révisé</th>
                                <th class="num">Engagé</th>
                                <th class="num">Payé</th>
                                <th class="w-40">Taux d'engagement</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($budgetExecution as $line)
                                <tr>
                                    <td>
                                        <span class="font-mono text-xs font-semibold text-primary-700">{{ $line['code'] }}</span>
                                        <span class="block text-xs text-muted">{{ Str::limit($line['label'], 40) }}</span>
                                    </td>
                                    <td class="text-xs text-muted">{{ $line['pap'] ?? '—' }}</td>
                                    <td class="num">{{ Format::money($line['revised']) }}</td>
                                    <td class="num">{{ Format::money($line['engaged']) }}</td>
                                    <td class="num">{{ Format::money($line['paid']) }}</td>
                                    <td><x-progress :value="$line['rate']" color="teal" showValue /></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="p-0!">
                                        <x-empty-state icon="chart" title="Aucune ligne budgétaire" description="Le budget de l'exercice ne comporte pas encore de lignes exécutées." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    @endunless
</div>
