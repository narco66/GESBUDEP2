<div>
    <x-page-header
        title="Ordonnancements"
        description="Émission des ordres de paiement à partir des liquidations validées."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Ordonnancements'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="download">Exporter</x-button>
            @can('payment_orders.create')
                <x-button wire:click="openCreate" icon="plus">Nouvel ordonnancement</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
        <x-stat-card label="Total" :value="$stats['total']" color="primary" icon="document" />
        <x-stat-card label="Émis" :value="$stats['ok']" color="success" icon="check-circle" />
        <x-stat-card label="En attente" :value="$stats['pending']" color="warning" icon="clock" />
        <x-stat-card label="Rejetés" :value="$stats['rejected']" color="danger" icon="x-circle" />
        <x-stat-card label="Montant ordonnancé" :value="\App\Support\Format::money($stats['amount'])" sub="FCFA" color="violet" icon="wallet" />
        <x-stat-card label="Taux" :value="\App\Support\Format::percent($stats['rate'], 1)" color="teal" icon="chart" :progress="$stats['rate']" />
    </div>

    {{-- Bandeau de synthèse par étape du circuit (Lot 7) : suivi du flux émission → paiement. --}}
    @if (!empty($synthesis))
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
            @foreach ($synthesis as $stage)
                <x-stat-card
                    :label="$stage['label']"
                    :value="$stage['count']"
                    :sub="\App\Support\Format::money($stage['amount']) . ' FCFA'"
                    :color="$stage['color']"
                    :icon="$stage['icon']" />
            @endforeach
        </div>
    @endif

    @if (session('success'))
        <div class="mb-4"><x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box></div>
    @endif
    @if (session('error'))
        <div class="mb-4"><x-alert variant="danger">{{ session('error') }}</x-alert></div>
    @endif

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (référence, bénéficiaire, liquidation)…" aria-label="Rechercher un ordonnancement" />
            <x-slot:filters>
                <x-form.select wire:model.live="statusFilter" aria-label="Filtrer par statut">
                    <option value="">Statut : Tous</option>
                    <option value="draft">Brouillon</option>
                    <option value="submitted">Soumis</option>
                    <option value="in_control">En contrôle</option>
                    <option value="approved">Approuvé</option>
                    <option value="signed">Mandat signé</option>
                    <option value="issued">Émis</option>
                    <option value="transmitted">Transmis</option>
                    <option value="received">Reçu (comptable)</option>
                    <option value="taken_charge">Pris en charge</option>
                    <option value="paid">Payé</option>
                    <option value="returned">Retourné</option>
                    <option value="rejected">Rejeté</option>
                    <option value="visa_refused">Visa refusé</option>
                    <option value="rejected_by_accountant">Rejeté (comptable)</option>
                    <option value="rectified">Rectifié</option>
                    <option value="reissued">Réémis</option>
                    <option value="cancelled">Annulé</option>
                </x-form.select>
                <x-form.select wire:model.live="typeFilter" aria-label="Filtrer par type d'ordonnancement">
                    <option value="">Type : Tous</option>
                    @foreach ($orderTypes as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="resetFilters">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Référence</th>
                        <th>Type</th>
                        <th>Liquidation</th>
                        <th>Fournisseur</th>
                        <th class="num">Montant ordonnancé</th>
                        <th>Date</th>
                        <th>Statut</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr wire:key="order-{{ $order->id }}">
                            <td>
                                <a href="{{ route('depense.ordonnancements.show', $order) }}"
                                   class="focus-ring rounded font-semibold text-primary-700 hover:underline">
                                    {{ $order->reference }}
                                </a>
                            </td>
                            <td><span class="text-sm text-ink">{{ $orderTypes[$order->order_type] ?? ucfirst((string) $order->order_type) }}</span></td>
                            <td class="text-muted">{{ $order->liquidation?->reference ?? '—' }}</td>
                            <td class="text-ink">{{ $order->liquidation?->commitment?->thirdParty?->legal_name ?? '—' }}</td>
                            <td class="num">@montant($order->ordered_amount)</td>
                            <td class="text-muted">@dateFr($order->order_date)</td>
                            <td><x-badge-statut :status="$order->status" /></td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('depense.ordonnancements.show', $order) }}"
                                       class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700"
                                       aria-label="Consulter">
                                        <x-icon name="eye" class="h-4 w-4" />
                                    </a>
                                    @if (in_array($order->status, ['draft', 'in_control']))
                                        @can('payment_orders.validate')
                                            <x-button size="sm" variant="success" wire:click="emit('{{ $order->id }}')" wire:confirm="Émettre cet ordonnancement ?">Émettre</x-button>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-0!">
                                <x-empty-state icon="document" title="Aucun ordonnancement"
                                    description="Aucun ordonnancement ne correspond à votre recherche. Émettez-en un à partir d'une liquidation validée.">
                                    @can('payment_orders.create')
                                        <x-button wire:click="openCreate" icon="plus">Nouvel ordonnancement</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($orders instanceof \Illuminate\Contracts\Pagination\Paginator)
            <x-slot:footer>
                <x-pagination :paginator="$orders" label="ordonnancements" />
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

<x-modal :feedback="$modalFeedback ?? null" :show="$showModal" title="Nouvel ordonnancement" size="lg">
        <x-form.select label="Liquidation validée" name="liquidation_id" required wire:model="liquidation_id" placeholder="— Sélectionner —">
            @foreach ($validatedLiquidations as $liq)
                <option value="{{ $liq->id }}">{{ $liq->reference }} — {{ $liq->commitment?->thirdParty?->legal_name }} (@montant($liq->net_amount) FCFA)</option>
            @endforeach
        </x-form.select>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check">Créer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
