<div>
    <x-page-header
        title="Liquidation {{ $liquidation->reference }}"
        description="Engagement {{ $liquidation->commitment?->reference }} — {{ $liquidation->commitment?->thirdParty?->legal_name }}"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Liquidations', 'url' => route('depense.liquidations')],
            ['label' => $liquidation->reference],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow-left" :href="route('depense.liquidations')">Retour à la liste</x-button>

            @can('liquidations.print')
                @if (in_array($liquidation->status, ['validated', 'accounted', 'transmitted', 'partially_ordered', 'fully_ordered']))
                    <x-button variant="navy" icon="printer" :href="route('depense.liquidations.fiche', $liquidation)" target="_blank">Fiche PDF</x-button>
                @elseif ($liquidation->status !== 'draft')
                    <x-button variant="secondary" icon="printer" :href="route('depense.liquidations.fiche', $liquidation)" target="_blank">Éditer (provisoire)</x-button>
                @endif
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box>
        </div>
    @endif

    {{-- Bandeau de synthèse (Lot 7) : identité de la liquidation sur toute la fiche. --}}
    <div class="mb-4 grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-border bg-border sm:grid-cols-3 lg:grid-cols-6">
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Nature</dt>
            <dd class="text-sm font-medium text-ink">{{ ['unique' => 'Unique', 'partial' => 'Partielle', 'definitive' => 'Définitive', 'rectificative' => 'Rectificative'][$liquidation->liquidation_type] ?? $liquidation->liquidation_type }}</dd>
        </div>
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Tiers</dt>
            <dd class="truncate text-sm font-medium text-ink" title="{{ $liquidation->commitment?->thirdParty?->legal_name }}">{{ $liquidation->commitment?->thirdParty?->legal_name ?? '—' }}</dd>
        </div>
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Montant brut</dt>
            <dd class="num text-sm font-medium text-ink">@montant($liquidation->gross_amount)</dd>
        </div>
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Net à payer</dt>
            <dd class="num text-sm font-bold text-ink">@montant($liquidation->net_amount)</dd>
        </div>
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Reste engagement</dt>
            <dd class="num text-sm font-medium {{ $reconciliation['remaining'] > 0.0001 ? 'text-warning-700' : 'text-success-700' }}">@montant($reconciliation['remaining'])</dd>
        </div>
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Statut</dt>
            <dd class="mt-0.5"><x-badge-statut :status="$liquidation->status" /></dd>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- Colonne principale : détail de la liquidation --}}
        <div class="space-y-4 lg:col-span-2">
            <x-card title="Informations générales" accent>
                <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Référence</dt>
                        <dd class="mt-1 text-sm font-semibold text-ink">{{ $liquidation->reference }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Exercice</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $liquidation->exercise?->label ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Engagement</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $liquidation->commitment?->reference ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Tiers / Fournisseur</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $liquidation->commitment?->thirdParty?->legal_name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Référence facture</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $liquidation->invoice_reference ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Date de facture</dt>
                        <dd class="mt-1 text-sm text-ink">{{ $liquidation->invoice_date ? \App\Support\Format::dateFr($liquidation->invoice_date) : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Statut</dt>
                        <dd class="mt-1"><x-badge-statut :status="$liquidation->status" /></dd>
                    </div>
                </dl>
            </x-card>

            @php($liqLocked = in_array($liquidation->status, ['validated', 'accounted', 'transmitted', 'partially_ordered', 'fully_ordered', 'rejected', 'visa_refused', 'cancelled', 'closed', 'archived']))
            <x-card title="Décompte de la liquidation" accent :padding="false">
                <div class="overflow-x-auto">
                    <table class="gb-table">
                        <thead>
                            <tr>
                                <th>Élément</th>
                                <th class="num">Montant</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td class="text-ink">Montant brut liquidable</td><td class="num">@montant($liquidation->gross_amount)</td></tr>
                            <tr><td class="text-ink-soft">TVA retenue à la source</td><td class="num text-ink-soft">− @montant($liquidation->taxes_amount)</td></tr>
                            <tr><td class="text-ink-soft">Retenue de garantie</td><td class="num text-ink-soft">− @montant($liquidation->retention_guarantee)</td></tr>
                            <tr><td class="text-ink-soft">Retenue fiscale</td><td class="num text-ink-soft">− @montant($liquidation->retention_fiscal)</td></tr>
                            <tr><td class="text-ink-soft">Retenue sociale</td><td class="num text-ink-soft">− @montant($liquidation->retention_social)</td></tr>
                            <tr><td class="text-ink-soft">Pénalités</td><td class="num text-ink-soft">− @montant($liquidation->penalties_amount)</td></tr>
                            <tr><td class="text-ink-soft">Avances récupérées</td><td class="num text-ink-soft">− @montant($liquidation->advances_amount)</td></tr>
                            <tr><td class="text-ink-soft">Avoirs</td><td class="num text-ink-soft">− @montant($liquidation->credit_notes_amount)</td></tr>
                            <tr><td class="text-ink-soft">Remises</td><td class="num text-ink-soft">− @montant($liquidation->discounts_amount)</td></tr>
                        </tbody>
                        <tfoot>
                            <tr class="total-row">
                                <td class="text-right font-semibold text-ink">Montant net à payer</td>
                                <td class="num font-bold text-ink">@montant($liquidation->net_amount)</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-5 py-3">
                    <p class="text-xs italic text-muted">{{ \App\Support\Format::enLettres($liquidation->net_amount) }}</p>
                    @unless ($liqLocked)
                        @can('liquidations.create')
                            <x-button size="sm" variant="secondary" icon="calculator" wire:click="openCalcModal">Recalculer (référentiel)</x-button>
                        @endcan
                    @endunless
                </div>

                @php($prep = in_array($liquidation->status, ['service_done', 'service_certified', 'in_control', 'returned', 'resubmitted', 'in_calculation']))
                @php($underControl = in_array($liquidation->status, ['service_done', 'service_certified', 'in_control', 'submitted', 'resubmitted', 'technical_control', 'financial_control', 'visa_granted']))
                @if ($prep || $underControl)
                    <div class="flex flex-wrap items-center gap-2 border-t border-border px-5 py-4">
                        {{-- Gestionnaire : soumission au contrôle. --}}
                        @if ($prep)
                            @can('liquidations.create')
                                <x-button variant="secondary" icon="paper-airplane" wire:click="submit" wire:confirm="Soumettre la liquidation au contrôle ?">
                                    Soumettre au contrôle
                                </x-button>
                            @endcan
                        @endif

                        {{-- Contrôleur : validation / retour / refus de visa / rejet / suspension. --}}
                        @if ($underControl)
                            @can('liquidations.validate')
                                <x-button variant="success" icon="check-circle" wire:click="validateLiquidation" wire:confirm="Confirmer la validation de la liquidation ?">
                                    Valider
                                </x-button>
                                <x-button variant="secondary" icon="arrow-left" wire:click="openReason('return')">Retourner</x-button>
                                <x-button variant="danger-outline" icon="x-circle" wire:click="openReason('refuse')">Refuser le visa</x-button>
                                <x-button variant="danger-outline" icon="trash" wire:click="openReason('reject')">Rejeter</x-button>
                                <x-button variant="ghost" icon="pause" wire:click="openReason('suspend')">Suspendre</x-button>
                            @endcan
                        @endif
                    </div>
                @endif

                {{-- Actions post-validation (Lots 6 & 9) : comptabilisation, transmission, rectification, définitive. --}}
                @if (in_array($liquidation->status, ['validated', 'accounted']))
                    <div class="flex flex-wrap items-center gap-2 border-t border-border px-5 py-4">
                        @can('liquidations.validate')
                            @if ($liquidation->status === 'validated')
                                <x-button variant="secondary" icon="calculator" wire:click="accountLiquidation" wire:confirm="Comptabiliser la liquidation ?">Comptabiliser</x-button>
                            @endif
                            @if ($liquidation->transmitted_at === null)
                                <x-button variant="success" icon="paper-airplane" wire:click="transmit" wire:confirm="Transmettre la liquidation à l'ordonnancement ?">Transmettre à l'ordonnancement</x-button>
                            @endif
                            <x-button variant="navy" icon="lock-closed" wire:click="markDefinitive"
                                wire:confirm="Marquer cette liquidation définitive et clôturer le cycle de liquidation de l'engagement ?">
                                Marquer définitive
                            </x-button>
                        @endcan
                        @can('liquidations.rectify')
                            @if ($liquidation->status === 'validated')
                                <x-button variant="secondary" icon="pencil-square" wire:click="openRectify">Rectifier</x-button>
                            @endif
                        @endcan
                    </div>
                @elseif ($liquidation->liquidation_type === 'rectificative')
                    <div class="border-t border-border px-5 py-3 text-xs text-muted">
                        Liquidation rectificative (version {{ $liquidation->version }}) rattachée à une liquidation antérieure.
                    </div>
                @endif
            </x-card>

            <x-modal :feedback="$modalFeedback ?? null" :show="$showRectifyModal" close="$set('showRectifyModal', false)" title="Rectifier la liquidation" size="md">
                <p class="mb-3 text-sm text-muted">La liquidation validée reste immuable : une nouvelle version rectificative est créée et repart au contrôle.</p>
                <div class="space-y-3">
                    <x-form.input type="number" step="0.01" min="1" label="Montant brut rectifié" name="rectify_gross" wire:model="rectify_gross" />
                    <x-form.textarea label="Motif de rectification" name="rectify_reason" rows="3" required wire:model="rectify_reason"
                        placeholder="Motif obligatoire (min. 3 caractères)" />
                </div>
                <x-slot:footer>
                    <x-button variant="secondary" wire:click="$set('showRectifyModal', false)">Annuler</x-button>
                    <x-button variant="primary" wire:click="confirmRectify" icon="check">Créer la rectification</x-button>
                </x-slot:footer>
            </x-modal>

            <x-modal :feedback="$modalFeedback ?? null" :show="$showReasonModal" close="$set('showReasonModal', false)"
                :title="['return' => 'Retourner pour correction', 'reject' => 'Rejeter la liquidation', 'refuse' => 'Refuser le visa', 'suspend' => 'Suspendre la liquidation'][$reasonAction] ?? 'Motif'" size="md">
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

            {{-- Service fait & réception (Lot 3) : constatation + certification, réceptions et PV. --}}
            <x-card title="Service fait & réception" accent>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm text-muted">Constatation, certification du service fait et procès-verbaux de réception rattachés à l'engagement.</p>
                    @can('liquidations.receive')
                        <span class="flex flex-wrap gap-2">
                            <x-button size="sm" variant="secondary" icon="truck" :href="route('depense.liquidations.reception', $liquidation)">Nouvelle réception</x-button>
                            <x-button size="sm" variant="secondary" icon="clipboard-check" wire:click="openServiceModal">Constater le service fait</x-button>
                        </span>
                    @endcan
                </div>

                @if ($certifications->isEmpty() && $receipts->isEmpty())
                    <p class="text-sm text-muted-soft">Aucune constatation ni réception enregistrée pour cet engagement.</p>
                @endif

                @if ($certifications->isNotEmpty())
                    <div class="mb-3">
                        <div class="mb-1 text-xs font-semibold uppercase tracking-wide text-muted-soft">Service fait</div>
                        <ul class="divide-y divide-border">
                            @foreach ($certifications as $cert)
                                <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                                    <span class="text-ink">{{ $cert->reference }} <span class="text-muted">— {{ $cert->nature ?? 'service' }}</span></span>
                                    <span class="flex items-center gap-2">
                                        <x-badge-statut :status="$cert->status" />
                                        @if ($cert->has_blocking_reserve)
                                            <span class="rounded bg-danger-50 px-2 py-0.5 text-xs text-danger-600">Réserve bloquante</span>
                                        @endif
                                        @if ($cert->status === 'constated')
                                            @can('liquidations.certify-service')
                                                <x-button size="sm" variant="success" icon="check-circle"
                                                    wire:click="certifyService('{{ $cert->id }}')"
                                                    wire:confirm="Certifier le service fait ? (le certificateur doit être distinct du constatateur)">
                                                    Certifier
                                                </x-button>
                                            @endcan
                                        @elseif ($cert->status === 'certified')
                                            <span class="text-xs text-success-700">Certifié par {{ $cert->certifiedBy?->display_name ?? '—' }}</span>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($receipts->isNotEmpty())
                    <div>
                        <div class="mb-1 text-xs font-semibold uppercase tracking-wide text-muted-soft">Réceptions</div>
                        <ul class="divide-y divide-border">
                            @foreach ($receipts as $r)
                                <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                                    <span class="text-ink">{{ $r->reference }} <span class="text-muted">— {{ $r->reception_type }}</span></span>
                                    <span class="flex items-center gap-2">
                                        <span class="text-xs text-muted">Conformité : {{ $r->conformity }}</span>
                                        <x-badge-statut :status="$r->pv_status" />
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-card>

            <x-modal :feedback="$modalFeedback ?? null" :show="$showServiceModal" close="$set('showServiceModal', false)" title="Constatation du service fait" size="md">
                <div class="space-y-3">
                    <x-form.input label="Nature du service" name="service_nature" wire:model="service_nature" placeholder="Prestation, fournitures, travaux…" />
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-form.input type="date" label="Période — début" name="service_period_start" wire:model="service_period_start" />
                        <x-form.input type="date" label="Période — fin" name="service_period_end" wire:model="service_period_end" />
                    </div>
                    <label class="flex items-center gap-2 text-sm text-ink">
                        <input type="checkbox" wire:model="service_blocking_reserve" class="rounded border-border" />
                        Réserve bloquante (empêche la certification tant qu'elle n'est pas levée)
                    </label>
                    <x-form.textarea label="Réserves / observations" name="service_reserves" rows="2" wire:model="service_reserves" />
                </div>
                <x-slot:footer>
                    <x-button variant="secondary" wire:click="$set('showServiceModal', false)">Annuler</x-button>
                    <x-button variant="primary" wire:click="constateService" icon="check">Enregistrer la constatation</x-button>
                </x-slot:footer>
            </x-modal>

            <x-modal :feedback="$modalFeedback ?? null" :show="$showCalcModal" close="$set('showCalcModal', false)" title="Calcul de la liquidation" size="lg">
                <p class="mb-3 text-sm text-muted">Taux préremplis depuis le référentiel (modifiables). Le montant net est recalculé côté serveur à partir du brut liquidable.</p>
                <div class="grid gap-3 sm:grid-cols-4">
                    <x-form.input type="number" step="0.01" min="0" max="100" label="TVA (%)" name="tva_rate" wire:model="tva_rate" />
                    <x-form.input type="number" step="0.01" min="0" max="100" label="Ret. garantie (%)" name="rg_rate" wire:model="rg_rate" />
                    <x-form.input type="number" step="0.01" min="0" max="100" label="Ret. fiscale (%)" name="rf_rate" wire:model="rf_rate" />
                    <x-form.input type="number" step="0.01" min="0" max="100" label="Ret. sociale (%)" name="rs_rate" wire:model="rs_rate" />
                    <x-form.input type="number" step="0.01" min="0" label="Pénalités" name="penalties_amount" wire:model="penalties_amount" />
                    <x-form.input type="number" step="0.01" min="0" label="Plafond pénalités" name="penalty_cap" wire:model="penalty_cap" />
                    <x-form.input type="number" step="0.01" min="0" label="Avance récupérée" name="advance_recovery" wire:model="advance_recovery" />
                    <x-form.input type="number" step="0.01" min="0" label="Avoirs" name="credit_notes_amount" wire:model="credit_notes_amount" />
                    <x-form.input type="number" step="0.01" min="0" label="Remises" name="discounts_amount" wire:model="discounts_amount" />
                </div>
                <x-slot:footer>
                    <x-button variant="secondary" wire:click="$set('showCalcModal', false)">Annuler</x-button>
                    <x-button variant="primary" wire:click="recompute" icon="calculator">Recalculer</x-button>
                </x-slot:footer>
            </x-modal>

            @livewire('shared.document-attachments', ['entityType' => 'Liquidation', 'entityId' => $liquidation->id], key('liq-docs-'.$liquidation->id))
        </div>

        {{-- Colonne latérale : circuit de validation + aide contextuelle --}}
        <div class="space-y-4">
            <x-workflow-timeline :entity="$liquidation" />

            {{-- Rapprochement engagement–facture–réception–liquidation (Lot 6). --}}
            <x-card title="Rapprochement" accent>
                <dl class="space-y-2 text-sm">
                    @foreach ($reconciliation['rows'] as $row)
                        <div class="flex items-center justify-between">
                            <dt class="text-muted">{{ $row['label'] }}</dt>
                            <dd class="tabular text-ink">@montant($row['value'])</dd>
                        </div>
                    @endforeach
                </dl>
                @if (abs($reconciliation['ecart_facture']) > 0.01)
                    <p class="mt-3 rounded-lg bg-warning-50 px-3 py-2 text-xs text-warning-700">
                        Écart facturé / liquidé : @montant($reconciliation['ecart_facture']).
                    </p>
                @endif
            </x-card>

            <x-info-box title="À savoir">
                La liquidation constate le service fait et arrête le montant net à payer au tiers. Une fois validée,
                elle rend l'ordonnancement possible.
            </x-info-box>
        </div>
    </div>
</div>
