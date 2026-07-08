@php
    // Libellés FR des moyens de paiement (présentation uniquement ; aucune couleur en dur).
    $moyensPaiement = [
        'transfer' => 'Virement',
        'virement' => 'Virement',
        'check' => 'Chèque',
        'cheque' => 'Chèque',
        'cash' => 'Espèces',
        'especes' => 'Espèces',
        'card' => 'Carte',
        'direct_debit' => 'Prélèvement',
        'prelevement' => 'Prélèvement',
    ];
@endphp

<div>
    <x-page-header
        title="Paiements"
        description="Exécution des règlements et rapprochement bancaire des paiements de l'exercice."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Paiements'],
        ]"
    >
        <x-slot:actions>
            @can('payments.reconcile')
                <x-button variant="secondary" icon="download" :href="route('depense.paiements.export.reconciliation')">
                    Export rapprochement
                </x-button>
            @endcan
            @can('payments.create')
                <x-button variant="navy" icon="plus" wire:click="openCreate">Exécuter un paiement</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
        <x-stat-card label="Total" :value="$stats['total']" color="primary" icon="bank" />
        <x-stat-card label="Effectués" :value="$stats['ok']" color="success" icon="check-circle" />
        <x-stat-card label="En attente" :value="$stats['pending']" color="warning" icon="clock" />
        <x-stat-card label="Rejetés" :value="$stats['rejected']" color="danger" icon="x-circle" />
        <x-stat-card label="Montant payé" :value="\App\Support\Format::money($stats['amount'])" sub="FCFA" color="violet" icon="wallet" />
        <x-stat-card label="Taux" :value="\App\Support\Format::percent($stats['rate'], 1)" color="teal" icon="chart" :progress="$stats['rate']" />
    </div>

    {{-- Bandeau de synthèse par étape du circuit de paiement (Lot 7). --}}
    @if (!empty($synthesis))
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
            @foreach ($synthesis as $stage)
                <x-stat-card :label="$stage['label']" :value="$stage['count']"
                    :sub="\App\Support\Format::money($stage['amount']) . ' FCFA'" :color="$stage['color']" :icon="$stage['icon']" />
            @endforeach
        </div>
    @endif

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (référence, réf. bancaire, ordonnancement)…" aria-label="Rechercher un paiement" />
            <x-slot:filters>
                <x-form.select wire:model.live="statusFilter" aria-label="Filtrer par statut">
                    <option value="">Statut : Tous</option>
                    <option value="draft">Brouillon</option>
                    <option value="submitted">Soumis</option>
                    <option value="awaiting_treasury">Attente trésorerie</option>
                    <option value="scheduled">Programmé</option>
                    <option value="validated">Validé</option>
                    <option value="signed">Signé</option>
                    <option value="transmitted">Transmis banque</option>
                    <option value="executed">Exécuté</option>
                    <option value="reconciled">Rapproché</option>
                    <option value="paid">Payé</option>
                    <option value="rejected">Rejeté</option>
                    <option value="rejected_by_bank">Rejeté (banque)</option>
                    <option value="suspended">Suspendu</option>
                    <option value="cancelled">Annulé</option>
                    <option value="pending">En attente (legacy)</option>
                </x-form.select>
                <x-form.select wire:model.live="typeFilter" aria-label="Filtrer par type">
                    <option value="">Type : Tous</option>
                    @foreach ($typeLabels as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select wire:model.live="methodFilter" aria-label="Filtrer par mode">
                    <option value="">Mode : Tous</option>
                    <option value="transfer">Virement</option>
                    <option value="wire">Transfert</option>
                    <option value="check">Chèque</option>
                    <option value="cash">Espèces</option>
                    <option value="electronic">Électronique</option>
                    <option value="compensation">Compensation</option>
                    <option value="mobile">Mobile</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="resetFilters">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>N° Paiement</th>
                        <th>N° Ordonnancement</th>
                        <th>Bénéficiaire</th>
                        <th>Type</th>
                        <th class="num">Montant</th>
                        <th>Moyen de paiement</th>
                        <th>Date</th>
                        <th>Statut</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr wire:key="payment-{{ $payment->id }}">
                            <td>
                                <a href="{{ route('depense.paiements.show', $payment) }}"
                                   class="focus-ring rounded font-semibold text-primary-700 hover:underline">
                                    {{ $payment->reference }}
                                </a>
                            </td>
                            <td class="text-muted">{{ $payment->paymentOrder?->reference ?? '—' }}</td>
                            <td class="text-ink">{{ $payment->paymentOrder?->liquidation?->commitment?->thirdParty?->legal_name ?? '—' }}</td>
                            <td><span class="text-sm text-ink">{{ $typeLabels[$payment->payment_type] ?? ucfirst((string) $payment->payment_type) }}</span></td>
                            <td class="num">@montant($payment->amount)</td>
                            <td class="text-muted">
                                @if ($payment->payment_method)
                                    {{ $moyensPaiement[$payment->payment_method] ?? \Illuminate\Support\Str::of($payment->payment_method)->headline() }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-muted">@dateFr($payment->payment_date)</td>
                            <td><x-badge-statut :status="$payment->status" /></td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('depense.paiements.show', $payment) }}"
                                       class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700"
                                       aria-label="Consulter le paiement">
                                        <x-icon name="eye" class="h-4 w-4" />
                                    </a>
                                    @if ($payment->status === 'executed')
                                        @can('payments.reconcile')
                                            <x-button size="sm" variant="secondary" wire:click="reconcile('{{ $payment->id }}')">
                                                Rapprocher
                                            </x-button>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="p-0!">
                                <x-empty-state icon="wallet" title="Aucun paiement"
                                    description="Aucun paiement ne correspond à votre recherche. Exécutez un paiement à partir d'un ordonnancement émis pour commencer.">
                                    @can('payments.create')
                                        <x-button icon="plus" wire:click="openCreate">Exécuter un paiement</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($payments instanceof \Illuminate\Contracts\Pagination\Paginator)
            <x-slot:footer>
                <x-pagination :paginator="$payments" label="paiements" />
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

<x-modal :feedback="$modalFeedback ?? null" :show="$showModal" title="Exécuter un paiement" size="lg">
        <div class="space-y-4">
            <x-form.select label="Ordonnancement émis" name="payment_order_id" required
                wire:model="payment_order_id" placeholder="— Sélectionner —">
                @foreach ($issuedOrders as $order)
                    <option value="{{ $order->id }}">
                        {{ $order->reference }} — {{ $order->liquidation?->commitment?->thirdParty?->legal_name }} (@montant($order->ordered_amount))
                    </option>
                @endforeach
            </x-form.select>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input label="Montant (FCFA)" name="amount" type="number" min="1" required wire:model="amount" />
                <x-form.date label="Date de paiement" name="payment_date" required wire:model="payment_date" />
            </div>

            <x-form.select label="Compte bénéficiaire" name="third_party_bank_account_id"
                wire:model="third_party_bank_account_id" placeholder="— Optionnel —">
                @foreach ($bankAccounts as $account)
                    <option value="{{ $account->id }}">
                        {{ $account->thirdParty?->legal_name }} — {{ $account->bank_name }} ({{ $account->iban_or_account }})
                    </option>
                @endforeach
            </x-form.select>

            <x-form.input label="Référence bancaire" name="bank_reference" wire:model="bank_reference" />
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check">Exécuter</x-button>
        </x-slot:footer>
    </x-modal>
</div>
