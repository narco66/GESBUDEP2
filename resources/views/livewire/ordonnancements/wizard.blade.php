<div>
    <x-page-header
        title="Ordonnancement {{ $order->reference }}"
        description="Liquidation {{ $order->liquidation?->reference }} — {{ $order->liquidation?->commitment?->thirdParty?->legal_name }}"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Ordonnancements', 'url' => route('depense.ordonnancements')],
            ['label' => $order->reference],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="printer" :href="route('depense.ordonnancements.mandat', $order)" target="_blank">Imprimer le mandat</x-button>
            <x-button variant="secondary" icon="arrow-left" :href="route('depense.ordonnancements')">Retour à la liste</x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box>
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- Colonne principale : détail de l'ordre de paiement --}}
        <div class="space-y-4 lg:col-span-2">
            <x-card title="Informations générales" accent>
                <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Référence</dt>
                        <dd class="mt-1 text-sm font-semibold text-ink">{{ $order->reference }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Exercice</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $order->exercise?->label ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Liquidation</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $order->liquidation?->reference ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Tiers / Fournisseur</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $order->liquidation?->commitment?->thirdParty?->legal_name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Date d'ordonnancement</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $order->order_date ? \App\Support\Format::dateFr($order->order_date) : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Transmis le</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $order->transmitted_at ? \App\Support\Format::dateHeureFr($order->transmitted_at) : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Statut</dt>
                        <dd class="mt-1"><x-badge-statut :status="$order->status" /></dd>
                    </div>
                </dl>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-canvas-subtle px-4 py-3">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-muted-soft">Montant ordonné</p>
                        <p class="mt-0.5 text-lg font-bold text-ink">@montant($order->ordered_amount)</p>
                    </div>
                    <x-badge-statut :status="$order->status" />
                </div>

                @php($prep = in_array($order->status, ['draft', 'in_preparation', 'returned', 'resubmitted', 'awaiting_completion']))
                @php($underControl = in_array($order->status, ['draft', 'in_control', 'submitted', 'resubmitted', 'financial_control', 'visa_granted', 'in_approval', 'awaiting_visa']))
                @if ($prep || $underControl || in_array($order->status, ['approved', 'signed', 'ready_to_transmit']))
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        {{-- Gestionnaire : soumission au contrôle. --}}
                        @if ($prep)
                            @can('payment_orders.create')
                                <x-button variant="secondary" icon="paper-airplane" wire:click="submit" wire:confirm="Soumettre l'ordonnancement au contrôle ?">
                                    Soumettre au contrôle
                                </x-button>
                            @endcan
                        @endif

                        {{-- Ordonnateur : approbation / retour / refus de visa / rejet / suspension. --}}
                        @if ($underControl)
                            @can('payment_orders.validate')
                                <x-button variant="primary" icon="check" wire:click="approve" wire:confirm="Approuver l'ordonnancement ?">Approuver</x-button>
                                <x-button variant="secondary" icon="arrow-left" wire:click="openReason('return')">Retourner</x-button>
                                <x-button variant="danger-outline" icon="x-circle" wire:click="openReason('refuse')">Refuser le visa</x-button>
                                <x-button variant="danger-outline" icon="trash" wire:click="openReason('reject')">Rejeter</x-button>
                                <x-button variant="ghost" icon="clock" wire:click="openReason('suspend')">Suspendre</x-button>
                            @endcan
                        @endif

                        {{-- Signature du mandat par l'ordonnateur (Lot 5) : contrôlée par le référentiel de délégations. --}}
                        @if (in_array($order->status, ['approved', 'visa_granted', 'in_approval']))
                            @can('payment_orders.validate')
                                <x-button variant="primary" icon="pencil" wire:click="sign"
                                    wire:confirm="Signer le mandat de paiement (dans les limites de votre délégation) ?"
                                    :disabled="! empty($delegationIssues)">Signer le mandat</x-button>
                            @endcan
                        @endif

                        {{-- Émission de l'ordre de paiement (signé/approuvé/legacy). --}}
                        @if (in_array($order->status, ['draft', 'in_control', 'approved', 'signed', 'ready_to_transmit']))
                            @can('payment_orders.validate')
                                <x-button variant="success" icon="check-circle" wire:click="emit" wire:confirm="Émettre l'ordre de paiement ?">Émettre l'ordre de paiement</x-button>
                            @endcan
                        @endif
                    </div>
                @endif

                {{-- Actions post-émission (Lot 4) : rectification versionnée & ordonnancement définitif. --}}
                @if (in_array($order->status, ['approved', 'issued']))
                    @can('payment_orders.validate')
                        <div class="mt-2 flex flex-wrap items-center gap-2 border-t border-border pt-4">
                            <x-button variant="secondary" icon="pencil" wire:click="openRectify">Rectifier</x-button>
                            <x-button variant="navy" icon="key" wire:click="markDefinitive"
                                wire:confirm="Marquer cet ordonnancement définitif et clôturer le cycle d'ordonnancement de la liquidation ?">
                                Marquer définitif
                            </x-button>
                        </div>
                    @endcan
                @elseif (in_array($order->status, ['returned', 'rejected', 'visa_refused', 'cancelled', 'returned_by_accountant']))
                    @can('payment_orders.validate')
                        <div class="mt-2 border-t border-border pt-4">
                            <x-button variant="secondary" icon="refresh" wire:click="reissue"
                                wire:confirm="Réémettre cet ordonnancement (nouvelle version) ?">Réémettre</x-button>
                        </div>
                    @endcan
                @endif
            </x-card>

            <x-modal :feedback="$modalFeedback ?? null" :show="$showRectifyModal" close="$set('showRectifyModal', false)" title="Rectifier l'ordonnancement" size="md">
                <p class="mb-3 text-sm text-muted">L'ordonnancement reste immuable : une nouvelle version rectificative est créée et repart au contrôle.</p>
                <div class="space-y-3">
                    <x-form.input type="number" step="0.01" min="1" label="Montant ordonnancé rectifié" name="rectify_amount" wire:model="rectify_amount" />
                    <x-form.textarea label="Motif de rectification" name="rectify_reason" rows="3" required wire:model="rectify_reason"
                        placeholder="Motif obligatoire (min. 3 caractères)" />
                </div>
                <x-slot:footer>
                    <x-button variant="secondary" wire:click="$set('showRectifyModal', false)">Annuler</x-button>
                    <x-button variant="primary" wire:click="confirmRectify" icon="check">Créer la rectification</x-button>
                </x-slot:footer>
            </x-modal>

            <x-modal :feedback="$modalFeedback ?? null" :show="$showReasonModal" close="$set('showReasonModal', false)"
                :title="['return' => 'Retourner pour correction', 'reject' => 'Rejeter l\'ordonnancement', 'refuse' => 'Refuser le visa', 'suspend' => 'Suspendre l\'ordonnancement'][$reasonAction] ?? 'Motif'" size="md">
                <p class="mb-3 text-sm text-muted">
                    {{ in_array($reasonAction, ['reject', 'refuse'])
                        ? 'Décision définitive. Précisez le motif.'
                        : 'Précisez le motif de la décision.' }}
                </p>
                <x-form.textarea label="Motif" name="reasonText" rows="4" required wire:model="reasonText"
                    placeholder="Motif obligatoire (min. 3 caractères)" />
                <x-slot:footer>
                    <x-button variant="secondary" wire:click="$set('showReasonModal', false)">Annuler</x-button>
                    <x-button :variant="in_array($reasonAction, ['reject', 'refuse']) ? 'danger' : 'secondary'" wire:click="confirmReason" icon="check">Confirmer</x-button>
                </x-slot:footer>
            </x-modal>

            {{-- Retenues & reversements (Lot 3) : lignes distinctes reprises de la liquidation. --}}
            <x-card title="Retenues & reversements" accent :padding="false">
                @if ($withholdings->isEmpty())
                    <p class="px-5 py-4 text-sm text-muted-soft">Aucune retenue à reverser sur cet ordonnancement.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead>
                                <tr>
                                    <th>Retenue</th>
                                    <th>Bénéficiaire du reversement</th>
                                    <th>Compte</th>
                                    <th class="num">Montant</th>
                                    <th>Reversement</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($withholdings as $w)
                                    <tr>
                                        <td class="text-ink">{{ $w->label }} <span class="text-xs text-muted">({{ $w->code }})</span></td>
                                        <td class="text-ink-soft">{{ $w->reversal_beneficiary ?? '—' }}</td>
                                        <td class="text-muted">{{ $w->account_code ?? '—' }}</td>
                                        <td class="num">@montant($w->amount)</td>
                                        <td><x-badge-statut :status="$w->reversal_status" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        </div>

        {{-- Colonne latérale : circuit de validation + aide contextuelle --}}
        <div class="space-y-4">
            <x-workflow-timeline :entity="$order" />

            {{-- Contrôle du bénéficiaire (Lot 3) : actif + compte bancaire au référentiel des tiers. --}}
            <x-card title="Contrôle du bénéficiaire" accent>
                @if (empty($beneficiaryIssues))
                    <p class="flex items-center gap-2 text-sm text-success-700">
                        <x-icon name="check-circle" class="h-4 w-4 shrink-0" /> Bénéficiaire actif, coordonnées bancaires disponibles.
                    </p>
                @else
                    <ul class="space-y-1 text-sm text-danger-600">
                        @foreach ($beneficiaryIssues as $issue)
                            <li class="flex items-center gap-2"><x-icon name="x-circle" class="h-4 w-4 shrink-0" /> {{ $issue }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-muted">L'approbation est bloquée tant que ces anomalies ne sont pas levées.</p>
                @endif
            </x-card>

            {{-- Délégation & mandat (Lot 5) : couverture de la signature + mandat signé immuable. --}}
            <x-card title="Mandat &amp; délégation" accent>
                @if ($mandate && $mandate->status === 'signed')
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-muted">N° de mandat</dt><dd class="font-medium">{{ $mandate->reference }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">Signé le</dt><dd>{{ optional($mandate->signed_at)->format('d/m/Y H:i') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">Signataire</dt><dd>{{ $mandate->signatory?->display_name ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">Délégation</dt><dd>{{ $mandate->delegation?->reference ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">Bénéficiaire</dt><dd class="text-right">{{ $mandate->beneficiary_name ?? '—' }}</dd></div>
                    </dl>
                    <p class="mt-2 flex items-center gap-2 text-xs text-success-700">
                        <x-icon name="key" class="h-3.5 w-3.5 shrink-0" /> Mandat signé — immuable.
                    </p>
                @elseif (in_array($order->status, ['approved', 'visa_granted', 'in_approval']))
                    @if (empty($delegationIssues))
                        <p class="flex items-center gap-2 text-sm text-success-700">
                            <x-icon name="check-circle" class="h-4 w-4 shrink-0" /> Une délégation active couvre la signature (signataire, plafond, période, périmètre).
                        </p>
                    @else
                        <ul class="space-y-1 text-sm text-danger-600">
                            @foreach ($delegationIssues as $issue)
                                <li class="flex items-start gap-2"><x-icon name="x-circle" class="mt-0.5 h-4 w-4 shrink-0" /> {{ $issue }}</li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-muted">La signature du mandat est bloquée tant qu'une délégation valide ne couvre pas ce mandat.</p>
                    @endif
                @else
                    <p class="text-sm text-muted">Le mandat sera signé par l'ordonnateur après approbation, dans les limites de sa délégation.</p>
                @endif
            </x-card>

            <x-info-box title="À savoir">
                L'ordonnancement émet l'ordre de payer au comptable sur la base de la liquidation validée. Après approbation,
                l'ordonnateur signe le mandat (dans les limites de sa délégation), puis l'ordre est émis et transmis au paiement.
            </x-info-box>
        </div>
    </div>
</div>
