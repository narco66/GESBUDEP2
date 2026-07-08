<div>
    <x-page-header
        title="Liquidations"
        description="Constatation du service fait et validation de la dette."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Liquidations'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="download">Exporter</x-button>
            @can('liquidations.create')
                <x-button wire:click="openCreate" icon="plus">Nouvelle liquidation</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
        <x-stat-card label="Total" :value="$stats['total']" color="primary" icon="clipboard" />
        <x-stat-card label="Validées" :value="$stats['ok']" color="success" icon="check-circle" />
        <x-stat-card label="En cours" :value="$stats['pending']" color="warning" icon="clock" />
        <x-stat-card label="Rejetées" :value="$stats['rejected']" color="danger" icon="x-circle" />
        <x-stat-card label="Montant liquidé" :value="\App\Support\Format::money($stats['amount'])" sub="FCFA" color="violet" icon="wallet" />
        <x-stat-card label="Taux" :value="\App\Support\Format::percent($stats['rate'], 1)" color="teal" icon="chart" :progress="$stats['rate']" />
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Retenues (cumul)" :value="\App\Support\Format::money($retenues)" sub="FCFA" color="amber" icon="scissors" />
        <x-stat-card label="Net à payer (cumul)" :value="\App\Support\Format::money($netTotal)" sub="FCFA" color="violet" icon="wallet" />
        <x-stat-card label="Services faits à liquider" :value="$toLiquidate" sub="certifiés non liquidés" :color="$toLiquidate > 0 ? 'danger' : 'teal'" icon="clock" />
    </div>


    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (référence, n° facture)…" />
            <x-slot:filters>
                <x-form.select wire:model.live="statusFilter">
                    <option value="">Statut : Tous</option>
                    <option value="service_done">Service fait</option>
                    <option value="service_certified">Service certifié</option>
                    <option value="submitted">Soumise</option>
                    <option value="in_control">En contrôle</option>
                    <option value="validated">Validée</option>
                    <option value="rectified">Rectifiée</option>
                    <option value="rejected">Rejetée</option>
                    <option value="visa_refused">Visa refusé</option>
                    <option value="suspended">Suspendue</option>
                </x-form.select>
                <x-form.select wire:model.live="typeFilter">
                    <option value="">Type : Tous</option>
                    <option value="unique">Unique</option>
                    <option value="partial">Partielle</option>
                    <option value="definitive">Définitive</option>
                    <option value="rectificative">Rectificative</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="resetFilters">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Référence</th>
                        <th>Engagement</th>
                        <th>Fournisseur</th>
                        <th>Nature</th>
                        <th class="num">Brut</th>
                        <th class="num">Retenues</th>
                        <th class="num">Net à payer</th>
                        <th>Statut</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($liquidations as $liq)
                        <tr wire:key="liq-{{ $liq->id }}">
                            <td>
                                <a href="{{ route('depense.liquidations.show', $liq) }}"
                                   class="focus-ring rounded font-semibold text-primary-700 hover:underline">
                                    {{ $liq->reference }}
                                </a>
                            </td>
                            <td class="text-muted">{{ $liq->commitment?->reference ?? '—' }}</td>
                            <td class="text-ink">{{ $liq->commitment?->thirdParty?->legal_name ?? '—' }}</td>
                            <td>
                                @php($typeLabels = ['unique' => 'Unique', 'partial' => 'Partielle', 'definitive' => 'Définitive', 'rectificative' => 'Rectificative'])
                                <span class="text-xs text-ink-soft">{{ $typeLabels[$liq->liquidation_type] ?? $liq->liquidation_type }}</span>
                            </td>
                            <td class="num text-muted">@montant($liq->gross_amount)</td>
                            <td class="num text-muted">@montant((float) $liq->deductions_amount + (float) $liq->taxes_amount + (float) $liq->penalties_amount)</td>
                            <td class="num font-medium">@montant($liq->net_amount)</td>
                            <td><x-badge-statut :status="$liq->status" /></td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('depense.liquidations.show', $liq) }}"
                                       class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700"
                                       aria-label="Consulter">
                                        <x-icon name="eye" class="h-4 w-4" />
                                    </a>
                                    @if (in_array($liq->status, ['service_done', 'service_certified', 'in_control', 'submitted', 'resubmitted', 'technical_control', 'financial_control']))
                                        @can('liquidations.validate')
                                            <x-button size="sm" variant="success" wire:click="validateLiquidation('{{ $liq->id }}')">Valider</x-button>
                                            {{-- Retour / rejet / refus de visa motivés : via la fiche (motif obligatoire). --}}
                                            <x-button size="sm" variant="secondary" icon-trailing="arrow-right" :href="route('depense.liquidations.show', $liq)">Traiter</x-button>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="p-0!">
                                <x-empty-state icon="document" title="Aucune liquidation"
                                    description="Aucune liquidation ne correspond à votre recherche. Constatez un service fait pour commencer.">
                                    @can('liquidations.create')
                                        <x-button wire:click="openCreate" icon="plus">Nouvelle liquidation</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($liquidations instanceof \Illuminate\Contracts\Pagination\Paginator)
            <x-slot:footer>
                <x-pagination :paginator="$liquidations" label="liquidations" />
            </x-slot:footer>
        @endif
    </x-card>

        @if (!empty($statusChart['labels']))
        <div class="mt-6">
            <x-card title="Répartition par statut" accent>
                <div class="mx-auto max-w-md">
                    <x-chart type="doughnut" :labels="$statusChart['labels']" :datasets="[['data' => $statusChart['data']]]" :height="260" />
                </div>
            </x-card>
        </div>
    @endif

<x-modal :feedback="$modalFeedback ?? null" :show="$showModal" title="Nouvelle liquidation" size="lg">
        <div class="space-y-4">
            <x-form.select label="Engagement visé" name="commitment_id" required wire:model="commitment_id" placeholder="— Sélectionner —">
                @foreach ($eligibleCommitments as $c)
                    <option value="{{ $c->id }}">{{ $c->reference }} — {{ $c->thirdParty?->legal_name }} (@montant($c->total_amount) FCFA)</option>
                @endforeach
            </x-form.select>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input label="N° facture" name="invoice_reference" wire:model="invoice_reference" placeholder="Ex : FA-2026-001" />
                <x-form.input label="Date facture" name="invoice_date" type="date" required wire:model="invoice_date" />
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <x-form.input label="Montant brut" name="gross_amount" type="number" min="1" required wire:model="gross_amount" />
                <x-form.input label="Taxes" name="taxes_amount" type="number" min="0" wire:model="taxes_amount" />
                <x-form.input label="Retenues" name="deductions_amount" type="number" min="0" wire:model="deductions_amount" />
            </div>
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check">Enregistrer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
