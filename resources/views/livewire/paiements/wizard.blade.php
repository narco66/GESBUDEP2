@php
    $order = $payment->paymentOrder;
    $liquidation = $order?->liquidation;
    $commitment = $liquidation?->commitment;
    $beneficiary = $commitment?->thirdParty ?? $payment->bankAccount?->thirdParty;
    $account = $payment->bankAccount;
@endphp

<div>
    <x-page-header
        title="Paiement {{ $payment->reference }}"
        description="Ordonnancement {{ $order?->reference ?? '—' }}"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Paiements', 'url' => route('depense.paiements')],
            ['label' => $payment->reference],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="printer" :href="route('depense.paiements.fiche', $payment)" target="_blank">
                Imprimer la fiche
            </x-button>
            <x-button variant="secondary" icon="arrow-left" :href="route('depense.paiements')">
                Retour à la liste
            </x-button>

            @if ($payment->status === 'executed')
                @can('payments.reconcile')
                    <x-button
                        variant="success"
                        icon="check-circle"
                        wire:click="reconcile"
                        wire:confirm="Confirmer le rapprochement bancaire de ce paiement ?"
                        aria-label="Rapprocher le paiement"
                    >
                        Rapprocher
                    </x-button>
                @endcan
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box>
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- Colonne principale --}}
        <div class="space-y-4 lg:col-span-2">
            {{-- Informations générales --}}
            <x-card title="Informations générales" accent>
                <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Référence</dt>
                        <dd class="mt-1 text-sm font-semibold text-ink">{{ $payment->reference }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Statut</dt>
                        <dd class="mt-1"><x-badge-statut :status="$payment->status" /></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Exercice</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $payment->exercise?->label ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Mode de paiement</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $payment->payment_method ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Date de paiement</dt>
                        <dd class="mt-1 text-sm text-ink">@dateFr($payment->payment_date)</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Date de valeur</dt>
                        <dd class="mt-1 text-sm text-ink">@dateFr($payment->value_date)</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Référence bancaire</dt>
                        <dd class="mt-1 text-sm font-mono text-ink">{{ $payment->bank_reference ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Montant du paiement</dt>
                        <dd class="mt-1 text-base font-bold text-ink">@montant($payment->amount)</dd>
                    </div>
                </dl>
            </x-card>

            {{-- Détail des montants (issu de la liquidation) --}}
            <x-card title="Détail des montants" accent :padding="false">
                @if ($liquidation)
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead>
                                <tr>
                                    <th>Libellé</th>
                                    <th class="num">Montant</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="text-ink">Montant brut (HT)</td>
                                    <td class="num">@montant($liquidation->gross_amount)</td>
                                </tr>
                                <tr>
                                    <td class="text-ink">Taxes (TVA)</td>
                                    <td class="num">@montant($liquidation->taxes_amount)</td>
                                </tr>
                                <tr>
                                    <td class="text-ink">Retenues / Déductions</td>
                                    <td class="num">@montant($liquidation->deductions_amount)</td>
                                </tr>
                                <tr>
                                    <td class="text-ink">Pénalités</td>
                                    <td class="num">@montant($liquidation->penalties_amount)</td>
                                </tr>
                                <tr>
                                    <td class="text-ink">Avances</td>
                                    <td class="num">@montant($liquidation->advances_amount)</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="total-row">
                                    <td class="text-right font-semibold text-ink">Net à payer</td>
                                    <td class="num font-bold text-ink">@montant($liquidation->net_amount)</td>
                                </tr>
                                <tr>
                                    <td class="text-right font-medium text-ink-soft">Montant effectivement payé</td>
                                    <td class="num font-semibold text-ink">@montant($payment->amount)</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @else
                    <div class="p-5">
                        <x-empty-state icon="currency" title="Détail indisponible"
                            description="Aucune liquidation n'est associée à ce paiement ; le détail des montants ne peut être présenté." />
                    </div>
                @endif
            </x-card>

            {{-- Bénéficiaire & informations bancaires --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <x-card title="Bénéficiaire" accent>
                    @if ($beneficiary)
                        <dl class="space-y-4">
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Raison sociale</dt>
                                <dd class="mt-1 text-sm font-semibold text-ink">{{ $beneficiary->legal_name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Code tiers</dt>
                                <dd class="mt-1 text-sm font-mono text-ink">{{ $beneficiary->code ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Pays</dt>
                                <dd class="mt-1 text-sm text-ink">{{ $beneficiary->country_label ?? '—' }}</dd>
                            </div>
                        </dl>
                    @else
                        <x-empty-state icon="user" title="Bénéficiaire inconnu"
                            description="Aucun tiers bénéficiaire n'est rattaché à ce paiement." />
                    @endif
                </x-card>

                <x-card title="Informations bancaires" accent>
                    @if ($account)
                        <dl class="space-y-4">
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Banque</dt>
                                <dd class="mt-1 text-sm font-semibold text-ink">{{ $account->bank_name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">IBAN / Numéro de compte</dt>
                                <dd class="mt-1 text-sm font-mono text-ink">{{ $account->iban_or_account ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Compte principal</dt>
                                <dd class="mt-1">
                                    @if ($account->is_primary)
                                        <x-badge variant="success" size="sm">Oui</x-badge>
                                    @else
                                        <x-badge variant="neutral" size="sm">Non</x-badge>
                                    @endif
                                </dd>
                            </div>
                            @if ($account->status)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Statut du compte</dt>
                                    <dd class="mt-1"><x-badge-statut :status="$account->status" /></dd>
                                </div>
                            @endif
                        </dl>
                    @else
                        <x-empty-state icon="bank" title="Compte non renseigné"
                            description="Aucun compte bancaire bénéficiaire n'est associé à ce paiement." />
                    @endif
                </x-card>
            </div>

            {{-- Engagement & liquidation associés --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <x-card title="Engagement associé" accent>
                    @if ($commitment)
                        <dl class="space-y-4">
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Référence</dt>
                                <dd class="mt-1 text-sm font-mono text-ink">{{ $commitment->reference }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Type</dt>
                                <dd class="mt-1">
                                    @if ($commitment->commitment_type)
                                        <x-badge-type :type="$commitment->commitment_type" />
                                    @else
                                        <span class="text-sm text-muted-soft">—</span>
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Date d'engagement</dt>
                                <dd class="mt-1 text-sm text-ink">@dateFr($commitment->commitment_date)</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Statut</dt>
                                <dd class="mt-1"><x-badge-statut :status="$commitment->status" /></dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Montant engagé</dt>
                                <dd class="mt-1 text-sm font-semibold text-ink">@montant($commitment->total_amount)</dd>
                            </div>
                        </dl>
                    @else
                        <x-empty-state icon="clipboard" title="Aucun engagement"
                            description="Ce paiement n'est pas rattaché à un engagement." />
                    @endif
                </x-card>

                <x-card title="Liquidation associée" accent>
                    @if ($liquidation)
                        <dl class="space-y-4">
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Référence</dt>
                                <dd class="mt-1 text-sm font-mono text-ink">{{ $liquidation->reference }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Facture</dt>
                                <dd class="mt-1 text-sm text-ink">{{ $liquidation->invoice_reference ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Date de facture</dt>
                                <dd class="mt-1 text-sm text-ink">@dateFr($liquidation->invoice_date)</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Statut</dt>
                                <dd class="mt-1"><x-badge-statut :status="$liquidation->status" /></dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Net à payer</dt>
                                <dd class="mt-1 text-sm font-semibold text-ink">@montant($liquidation->net_amount)</dd>
                            </div>
                        </dl>
                    @else
                        <x-empty-state icon="document" title="Aucune liquidation"
                            description="Ce paiement n'est pas rattaché à une liquidation." />
                    @endif
                </x-card>
            </div>

            {{-- Historique du paiement --}}
            <x-card title="Historique du paiement" accent>
                <x-empty-state icon="clock" title="Aucun historique disponible"
                    description="Le journal des actions de ce paiement n'est pas exposé par la fiche. Écart signalé : aucune relation d'historique n'est chargée sur l'entité paiement." />
            </x-card>
        </div>

        {{-- Rail latéral --}}
        <div class="space-y-4">
            {{-- Récapitulatif --}}
            <x-card title="Récapitulatif" accent>
                <div class="rounded-lg border border-border bg-canvas-subtle px-4 py-3">
                    <p class="text-xs font-medium uppercase tracking-wide text-muted-soft">Montant du paiement</p>
                    <p class="mt-0.5 text-lg font-bold text-ink">@montant($payment->amount)</p>
                </div>
                <div class="mt-4 flex items-center justify-between gap-2">
                    <span class="text-sm text-ink-soft">Statut</span>
                    <x-badge-statut :status="$payment->status" />
                </div>
                <div class="mt-3 flex items-center justify-between gap-2">
                    <span class="text-sm text-ink-soft">Date de paiement</span>
                    <span class="text-sm text-ink">@dateFr($payment->payment_date)</span>
                </div>
            </x-card>

            {{-- Chaîne de la dépense --}}
            <x-card title="Chaîne de la dépense" accent>
                <ol class="space-y-3 text-sm">
                    <li class="flex items-start justify-between gap-3">
                        <span class="text-muted-soft">Engagement</span>
                        <span class="text-right font-mono text-ink">{{ $commitment?->reference ?? '—' }}</span>
                    </li>
                    <li class="flex items-start justify-between gap-3">
                        <span class="text-muted-soft">Liquidation</span>
                        <span class="text-right font-mono text-ink">{{ $liquidation?->reference ?? '—' }}</span>
                    </li>
                    <li class="flex items-start justify-between gap-3">
                        <span class="text-muted-soft">Ordonnancement</span>
                        <span class="text-right font-mono text-ink">{{ $order?->reference ?? '—' }}</span>
                    </li>
                    <li class="flex items-start justify-between gap-3">
                        <span class="text-muted-soft">Paiement</span>
                        <span class="text-right font-mono font-semibold text-ink">{{ $payment->reference }}</span>
                    </li>
                </ol>
            </x-card>

            @if ($payment->status === 'executed')
                <x-info-box icon="info" title="Rapprochement à effectuer">
                    Ce paiement a été exécuté. Procédez au rapprochement bancaire une fois le débit confirmé sur le relevé.
                </x-info-box>
            @elseif ($payment->status === 'reconciled')
                <x-info-box icon="check-circle" title="Paiement rapproché">
                    Le rapprochement bancaire de ce paiement a été confirmé.
                </x-info-box>
            @endif
        </div>
    </div>
</div>
