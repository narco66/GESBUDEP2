<div>
    <x-page-header
        title="Engagement {{ $commitment->reference }}"
        description="{{ $commitment->thirdParty?->legal_name }}"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Engagements', 'url' => route('depense.engagements')],
            ['label' => $commitment->reference],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow-left" :href="route('depense.engagements')">Retour à la liste</x-button>

            @can('commitments.print')
                @if ($commitment->status === 'approved')
                    <x-button variant="navy" icon="printer" :href="route('depense.engagements.certificat', $commitment)" target="_blank">
                        Certificat PDF
                    </x-button>
                @elseif ($commitment->status !== 'draft')
                    <x-button variant="secondary" icon="printer" :href="route('depense.engagements.certificat', $commitment)" target="_blank">
                        Éditer (provisoire)
                    </x-button>
                @endif
            @endcan

            @can('commitments.validate')
                @if (in_array($commitment->status, ['draft', 'reserved', 'in_control']))
                    <x-button variant="danger-outline" icon="x-circle" wire:click="cancel"
                        wire:confirm="Annuler cet engagement ? Les crédits réservés seront libérés.">
                        Annuler l'engagement
                    </x-button>
                @endif
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box>
        </div>
    @endif

    <x-wizard-stepper :steps="$steps" :current="$step" />

    {{-- Bandeau de synthèse (Lot 7) : identité de l'engagement visible sur toutes les étapes. --}}
    <div class="mb-4 grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-border bg-border sm:grid-cols-3 lg:grid-cols-6">
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Nature</dt>
            <dd class="text-sm font-medium text-ink">{{ ['initial' => 'Initial', 'partial' => 'Partiel', 'complement' => 'Complémentaire'][$commitment->engagement_kind] ?? 'Initial' }}</dd>
        </div>
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Type</dt>
            <dd class="text-sm font-medium text-ink">{{ $engagementTypes[$commitment->engagement_type] ?? '—' }}</dd>
        </div>
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Tiers</dt>
            <dd class="truncate text-sm font-medium text-ink" title="{{ $commitment->thirdParty?->legal_name }}">{{ $commitment->thirdParty?->legal_name ?? '—' }}</dd>
        </div>
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Net engagé</dt>
            <dd class="num text-sm font-bold text-ink">@montant($commitment->netEngagedAmount())</dd>
        </div>
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Reste à engager</dt>
            <dd class="num text-sm font-medium {{ $remainingToCommit > 0.0001 ? 'text-warning-700' : 'text-success-700' }}">@montant($remainingToCommit)</dd>
        </div>
        <div class="bg-surface px-3 py-2">
            <dt class="text-[11px] uppercase tracking-wide text-muted-soft">Statut</dt>
            <dd class="mt-0.5"><x-badge-statut :status="$commitment->status" /></dd>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- Colonne principale : contenu de l'étape courante --}}
        <div class="space-y-4 lg:col-span-2">
            @if ($step === 1)
                {{-- Étape 1 — Informations générales --}}
                <x-card title="Étape 1 — Informations générales" accent>
                    <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Référence</dt>
                            <dd class="mt-1 text-sm font-semibold text-ink">{{ $commitment->reference }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Exercice</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $commitment->exercise?->label ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Besoin</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $commitment->need?->reference ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Tiers / Fournisseur</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $commitment->thirdParty?->legal_name ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Type d'engagement</dt>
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
                            <dd class="mt-1 text-sm text-ink">{{ $commitment->commitment_date ? \App\Support\Format::dateFr($commitment->commitment_date) : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Statut</dt>
                            <dd class="mt-1"><x-badge-statut :status="$commitment->status" /></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Montant total</dt>
                            <dd class="mt-1 text-base font-bold text-ink">@montant($commitment->total_amount)</dd>
                        </div>
                    </dl>
                </x-card>

                {{-- Engagement administratif : décision interne autorisant la dépense (composante distincte). --}}
                <x-card title="Engagement administratif" accent>
                    @if ($commitment->administrative_at)
                        <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                            <div><dt class="text-xs text-muted-soft">Mode d'acquisition</dt><dd class="text-sm text-ink">{{ $commitment->acquisition_mode ?? '—' }}</dd></div>
                            <div><dt class="text-xs text-muted-soft">Type d'engagement</dt><dd class="text-sm text-ink">{{ $engagementTypes[$commitment->engagement_type] ?? '—' }}</dd></div>
                            <div><dt class="text-xs text-muted-soft">Autorité compétente</dt><dd class="text-sm text-ink">{{ $commitment->authority?->display_name ?? '—' }}</dd></div>
                            @if ($commitment->description)
                                <div class="sm:col-span-2"><dt class="text-xs text-muted-soft">Justification / décision</dt><dd class="whitespace-pre-line text-sm text-ink-soft">{{ $commitment->description }}</dd></div>
                            @endif
                            <div><dt class="text-xs text-muted-soft">Décision enregistrée le</dt><dd class="text-sm text-ink">{{ \App\Support\Format::dateHeureFr($commitment->administrative_at) }}</dd></div>
                        </dl>
                    @else
                        <p class="text-sm text-muted">La décision administrative (autorisation interne de la dépense) n'a pas encore été enregistrée.</p>
                    @endif

                    @if (in_array($commitment->status, ['draft', 'reserved', 'in_control', 'returned']))
                        @can('commitments.create')
                            <div class="mt-4 space-y-4 border-t border-border pt-4">
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <x-form.select label="Mode d'acquisition" name="acquisition_mode" required wire:model="acquisition_mode" placeholder="— Sélectionner —">
                                        <option value="gre_a_gre">Gré à gré</option>
                                        <option value="consultation">Consultation</option>
                                        <option value="appel_offres">Appel d'offres</option>
                                        <option value="marche">Marché</option>
                                        <option value="convention">Convention</option>
                                        <option value="regie">Régie / autre</option>
                                    </x-form.select>
                                    <x-form.select label="Type d'engagement" name="engagement_type" wire:model.live="engagement_type" placeholder="— Sélectionner —"
                                                   help="Détermine les pièces justificatives obligatoires.">
                                        @foreach ($engagementTypes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    </x-form.select>
                                    <x-form.select label="Autorité compétente" name="authority_id" wire:model="authority_id" placeholder="— Sélectionner —">
                                        @foreach ($authorities as $a)<option value="{{ $a->id }}">{{ $a->display_name }}</option>@endforeach
                                    </x-form.select>
                                </div>
                                <x-form.textarea label="Justification / décision" name="admin_note" rows="2" wire:model="admin_note"
                                    help="Motivation de l'opportunité et de la régularité de la dépense au niveau interne." />
                                <x-button variant="primary" icon="check" wire:click="saveAdministrative">Enregistrer la décision administrative</x-button>
                            </div>
                        @endcan
                    @endif
                </x-card>

                {{-- Décomposition financière (HT / TVA / TTC / net) — calculs serveur. --}}
                <x-card title="Décomposition financière" accent>
                    <dl class="grid gap-x-6 gap-y-2 sm:grid-cols-2">
                        <div class="flex justify-between text-sm"><dt class="text-muted">Montant HT</dt><dd class="num text-ink">@montant($commitment->amount_ht)</dd></div>
                        <div class="flex justify-between text-sm"><dt class="text-muted">TVA</dt><dd class="num text-ink">@montant($commitment->taxes_amount)</dd></div>
                        <div class="flex justify-between text-sm"><dt class="text-muted">Montant TTC</dt><dd class="num font-bold text-ink">@montant($commitment->amount_ttc)</dd></div>
                        <div class="flex justify-between text-sm"><dt class="text-muted">Net prévisionnel</dt><dd class="num font-bold text-success-700">@montant($commitment->net_amount)</dd></div>
                    </dl>
                    <p class="mt-2 text-xs italic text-muted">{{ \App\Support\Format::enLettres($commitment->net_amount) }}</p>

                    @if (in_array($commitment->status, ['draft', 'reserved', 'in_control', 'returned']))
                        @can('commitments.create')
                            <div class="mt-4 grid gap-3 border-t border-border pt-4 sm:grid-cols-3">
                                <x-form.field label="Taux de TVA (%)" name="tva_rate">
                                    <input type="number" step="0.1" min="0" max="100" wire:model="tva_rate" class="gb-input text-right" />
                                </x-form.field>
                                <x-form.field label="Retenues" name="deductions_amount">
                                    <input type="number" step="0.01" min="0" wire:model="deductions_amount" class="gb-input text-right" />
                                </x-form.field>
                                <x-form.field label="Avances" name="advances_amount">
                                    <input type="number" step="0.01" min="0" wire:model="advances_amount" class="gb-input text-right" />
                                </x-form.field>
                                <x-form.field label="Remises" name="discounts_amount">
                                    <input type="number" step="0.01" min="0" wire:model="discounts_amount" class="gb-input text-right" />
                                </x-form.field>
                                <x-form.field label="Pénalités" name="penalties_amount">
                                    <input type="number" step="0.01" min="0" wire:model="penalties_amount" class="gb-input text-right" />
                                </x-form.field>
                                <div class="flex items-end">
                                    <x-button variant="primary" icon="check" wire:click="saveFinancials">Recalculer</x-button>
                                </div>
                            </div>
                        @endcan
                    @endif
                </x-card>
            @elseif ($step === 2)
                {{-- Étape 2 — Réservation budgétaire --}}
                <x-card title="Étape 2 — Réservation budgétaire" accent :padding="false">
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead>
                                <tr>
                                    <th>Description</th>
                                    <th class="num">Montant</th>
                                    <th>Réservation</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($commitment->lines as $line)
                                    <tr wire:key="line-{{ $line->id }}">
                                        <td class="text-ink">{{ $line->description }}</td>
                                        <td class="num">@montant($line->amount)</td>
                                        <td>
                                            @if ($line->creditReservation?->status === 'active')
                                                <x-badge variant="success" size="sm">Réservé</x-badge>
                                            @else
                                                <span class="text-xs text-muted-soft">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="p-0!">
                                            <x-empty-state icon="document" title="Aucune ligne"
                                                description="Cet engagement ne comporte aucune ligne budgétaire." />
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if ($commitment->lines->isNotEmpty())
                                <tfoot>
                                    <tr class="total-row">
                                        <td class="text-right font-semibold text-ink">Total</td>
                                        <td class="num font-bold text-ink">@montant($commitment->total_amount)</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>

                    @if (in_array($commitment->status, ['draft', 'in_control']))
                        @can('commitments.reserve')
                            <div class="border-t border-border px-5 py-4">
                                <x-button variant="success" icon="wallet" wire:click="reserve" wire:confirm="Confirmer la réservation des crédits ?">
                                    Réserver les crédits
                                </x-button>
                            </div>
                        @endcan
                    @endif
                </x-card>
            @elseif ($step === 3)
                {{-- Étape 3 — Engagement juridique --}}
                <x-card title="Étape 3 — Engagement juridique" accent>
                    @if ($commitment->contract)
                        <div class="flex items-start gap-3 rounded-lg border border-success-100 bg-success-50 px-4 py-3">
                            <x-icon name="check-circle" class="mt-0.5 h-5 w-5 shrink-0 text-success-600" />
                            <div>
                                <p class="text-sm font-semibold text-success-700">Contrat lié</p>
                                <p class="mt-0.5 text-sm text-ink">{{ $commitment->contract->reference }} — {{ $commitment->contract->title }}</p>
                            </div>
                        </div>
                    @elseif ($commitment->status === 'reserved')
                        @can('commitments.legal')
                            <div class="space-y-4">
                                <x-form.select label="Contrat existant" name="contract_id" wire:model="contract_id"
                                               help="Sélectionnez un contrat existant ou laissez vide pour en créer un nouveau.">
                                    <option value="">— Créer un nouveau contrat —</option>
                                    @foreach ($contracts as $c)
                                        <option value="{{ $c->id }}">{{ $c->reference }} — {{ $c->title }}</option>
                                    @endforeach
                                </x-form.select>

                                @if (! $contract_id)
                                    <div class="grid gap-4 sm:grid-cols-2">
                                        <x-form.input label="Référence du contrat" name="new_contract_reference" required
                                                      wire:model="new_contract_reference" placeholder="Ex : CTR-2026-014" />
                                        <x-form.input label="Intitulé du contrat" name="new_contract_title" required
                                                      wire:model="new_contract_title" placeholder="Ex : Fourniture de matériel" />
                                    </div>
                                @endif

                                <x-button variant="primary" icon="check" wire:click="saveLegal">
                                    Enregistrer l'engagement juridique
                                </x-button>
                            </div>
                        @endcan
                    @else
                        <x-info-box icon="info" title="Étape non disponible">
                            Complétez d'abord la réservation budgétaire avant de renseigner l'engagement juridique.
                        </x-info-box>
                    @endif
                </x-card>
            @elseif ($step === 4)
                {{-- Étape 4 — Engagement comptable --}}
                <x-card title="Étape 4 — Engagement comptable" accent>
                    <p class="mb-4 text-sm text-ink-soft">Vérification des imputations et des montants par ligne avant validation comptable.</p>

                    @if ($commitment->current_step >= 3 && $commitment->status === 'in_control' && $commitment->current_step < 4)
                        @can('commitments.account')
                            <x-button variant="success" icon="check" wire:click="saveAccounting">
                                Valider l'engagement comptable
                            </x-button>
                        @endcan
                    @elseif ($commitment->current_step >= 4)
                        <x-info-box icon="check-circle" title="Engagement comptable validé">
                            Les écritures comptables de l'engagement ont été enregistrées.
                        </x-info-box>
                    @endif
                </x-card>
            @else
                {{-- Étape 5 — Validation & certificat --}}
                <x-card title="Étape 5 — Validation &amp; certificat" accent>
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-canvas-subtle px-4 py-3">
                        <div>
                            <p class="text-xs font-medium uppercase tracking-wide text-muted-soft">Montant total de l'engagement</p>
                            <p class="mt-0.5 text-lg font-bold text-ink">@montant($commitment->total_amount)</p>
                        </div>
                        <x-badge-statut :status="$commitment->status" />
                    </div>

                    @php
                        $prepComplete = $commitment->current_step >= 4 && $commitment->status === 'in_control';
                        $visaEligible = $prepComplete || in_array($commitment->status, ['submitted', 'budget_control']);
                        $underControl = in_array($commitment->status, ['reserved', 'in_control', 'submitted', 'budget_control']);
                    @endphp

                    <div class="flex flex-wrap gap-2">
                        {{-- Gestionnaire : soumission du dossier préparé (ou re-soumission après retour). --}}
                        @if ($prepComplete || $commitment->status === 'returned')
                            @can('commitments.create')
                                <x-button variant="secondary" icon="paper-airplane" wire:click="submit" wire:confirm="Soumettre l'engagement au visa ?">
                                    Soumettre pour visa
                                </x-button>
                            @endcan
                        @endif

                        {{-- Responsable budgétaire : contrôle budgétaire distinct du visa. --}}
                        @if ($commitment->status === 'submitted')
                            @can('commitments.validate')
                                <x-button variant="secondary" icon="wallet" wire:click="budgetControl" wire:confirm="Valider le contrôle budgétaire ?">
                                    Contrôle budgétaire
                                </x-button>
                            @endcan
                        @endif

                        {{-- Contrôleur financier : visa / retour / refus de visa. --}}
                        @if ($visaEligible)
                            @can('commitments.validate')
                                <x-button variant="success" icon="check-circle" wire:click="approve" wire:confirm="Confirmer le visa de l'engagement ?">
                                    Viser l'engagement
                                </x-button>
                                <x-button variant="danger-outline" icon="x-circle" wire:click="openReason('refuse')">Refuser le visa</x-button>
                            @endcan
                        @endif

                        {{-- Retour pour correction / rejet motivés (contrôle). --}}
                        @if ($underControl)
                            @can('commitments.validate')
                                <x-button variant="secondary" icon="arrow-left" wire:click="openReason('return')">Retourner</x-button>
                                <x-button variant="danger-outline" icon="trash" wire:click="openReason('reject')">Rejeter</x-button>
                            @endcan
                        @endif
                    </div>

                    @if ($commitment->status === 'approved')
                        <x-info-box class="mt-4" icon="check-circle" title="Engagement visé et certifié">
                            L'engagement est validé. Le certificat d'engagement peut être imprimé depuis l'en-tête.
                        </x-info-box>

                        {{-- Réduction / dégagement d'un engagement visé (Lot 5). --}}
                        @can('commitments.validate')
                            <div class="mt-4 flex flex-wrap gap-2">
                                <x-button variant="secondary" icon="scissors" wire:click="openReduce">Réduire / dégager</x-button>
                                @if ($remainingToCommit > 0)
                                    @can('commitments.create')
                                        <x-button variant="secondary" icon="plus" wire:click="createComplement"
                                            wire:confirm="Créer un engagement complémentaire pour le solde restant du besoin ?">
                                            Engagement complémentaire
                                        </x-button>
                                    @endcan
                                @endif
                            </div>
                        @endcan
                    @elseif ($commitment->status === 'reduced')
                        <x-info-box class="mt-4" icon="info" title="Engagement réduit">
                            Montant réduit de <strong>@montant($commitment->reduced_amount)</strong> — net engagé :
                            <strong>@montant($commitment->netEngagedAmount())</strong>.
                            @if ($commitment->reduction_reason)<span class="block text-muted">Motif : {{ $commitment->reduction_reason }}</span>@endif
                        </x-info-box>
                    @elseif (in_array($commitment->status, ['returned', 'rejected', 'visa_refused']))
                        <x-info-box class="mt-4" icon="info" title="Dossier en décision">
                            Statut courant : <strong>{{ $commitment->statusEnum()?->label() ?? $commitment->status }}</strong>. Le motif figure dans le circuit de validation.
                        </x-info-box>
                    @endif
                </x-card>

                {{-- Pièces justificatives conditionnelles (Lot 6) : checklist requise selon le type d'engagement. --}}
                @if ($requiredDocs->isNotEmpty())
                    <x-card title="Pièces justificatives requises" accent>
                        <p class="mb-3 text-xs text-muted">Pièces obligatoires pour le type « {{ $engagementTypes[$commitment->engagement_type] ?? $commitment->engagement_type }} ». À joindre ci-dessous (avec le bon type) avant le visa.</p>
                        <ul class="space-y-2 text-sm">
                            @foreach ($requiredDocs as $rt)
                                @php($ok = ! $missingDocs->contains('code', $rt->code))
                                <li class="flex items-center gap-2">
                                    <x-icon name="{{ $ok ? 'check-circle' : 'x-circle' }}" class="h-4 w-4 shrink-0 {{ $ok ? 'text-success-600' : 'text-danger-500' }}" />
                                    <span class="{{ $ok ? 'text-ink' : 'text-danger-600' }}">{{ $rt->label }} <span class="text-xs text-muted">({{ $rt->code }})</span></span>
                                    <span class="ml-auto text-xs {{ $ok ? 'text-success-700' : 'text-danger-600' }}">{{ $ok ? 'Fournie' : 'Manquante' }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($missingDocs->isNotEmpty())
                            <p class="mt-3 flex items-center gap-1 rounded-lg bg-danger-50 px-3 py-2 text-xs text-danger-600">
                                <x-icon name="x-circle" class="h-4 w-4 shrink-0" /> Le visa est bloqué tant que ces pièces ne sont pas jointes.
                            </p>
                        @endif
                    </x-card>
                @endif

                @livewire('shared.document-attachments', ['entityType' => 'Commitment', 'entityId' => $commitment->id], key('docs-'.$commitment->id))

                <x-modal :feedback="$modalFeedback ?? null" :show="$showReasonModal" close="$set('showReasonModal', false)"
                    :title="['return' => 'Retourner pour correction', 'reject' => 'Rejeter l\'engagement', 'refuse' => 'Refuser le visa'][$reasonAction] ?? 'Motif'" size="md">
                    <p class="mb-3 text-sm text-muted">
                        {{ $reasonAction === 'return'
                            ? 'Le dossier repart au gestionnaire. Précisez ce qui doit être corrigé.'
                            : 'Décision définitive : les crédits réservés seront libérés. Précisez le motif.' }}
                    </p>
                    <x-form.textarea label="Motif" name="reasonText" rows="4" required wire:model="reasonText"
                        placeholder="Motif obligatoire (min. 3 caractères)" />
                    <x-slot:footer>
                        <x-button variant="secondary" wire:click="$set('showReasonModal', false)">Annuler</x-button>
                        <x-button :variant="$reasonAction === 'return' ? 'secondary' : 'danger'" wire:click="confirmReason" icon="check">Confirmer</x-button>
                    </x-slot:footer>
                </x-modal>

                <x-modal :feedback="$modalFeedback ?? null" :show="$showReduceModal" close="$set('showReduceModal', false)" title="Réduire / dégager l'engagement" size="md">
                    <p class="mb-3 text-sm text-muted">
                        Saisissez le <strong>nouveau montant engagé</strong> (inférieur au montant actuel de
                        <strong>@montant($commitment->netEngagedAmount())</strong>). Le solde dégagé revient au crédit disponible.
                        La réduction ne peut pas descendre sous le montant déjà liquidé.
                    </p>
                    <div class="space-y-3">
                        <x-form.input type="number" step="0.01" min="0" label="Nouveau montant engagé" name="reduceAmount" required wire:model="reduceAmount" />
                        <x-form.textarea label="Motif" name="reduceReason" rows="3" required wire:model="reduceReason"
                            placeholder="Motif obligatoire (min. 3 caractères)" />
                    </div>
                    <x-slot:footer>
                        <x-button variant="secondary" wire:click="$set('showReduceModal', false)">Annuler</x-button>
                        <x-button variant="primary" wire:click="confirmReduce" icon="check">Confirmer la réduction</x-button>
                    </x-slot:footer>
                </x-modal>
            @endif

            {{-- Pied d'étape : navigation --}}
            <div class="flex items-center justify-between">
                @if ($step > 1)
                    <x-button variant="secondary" icon="chevron-left" wire:click="goToStep({{ $step - 1 }})">Précédent</x-button>
                @else
                    <span></span>
                @endif

                @if ($step < 5 && $step < max($commitment->current_step, 1))
                    <x-button variant="primary" icon-trailing="chevron-right" wire:click="goToStep({{ $step + 1 }})">Suivant</x-button>
                @else
                    <span></span>
                @endif
            </div>
        </div>

        {{-- Colonne latérale : circuit de validation + aide contextuelle --}}
        <div class="space-y-4">
            <x-workflow-timeline :entity="$commitment" />

            <x-card title="Contrôle budgétaire" accent>
                <dl class="space-y-2 text-sm">
                    <div class="flex items-center justify-between"><dt class="text-muted">Crédit initial</dt><dd class="tabular text-ink">@montant($budgetSummary['initial'])</dd></div>
                    <div class="flex items-center justify-between"><dt class="text-muted">Crédit révisé</dt><dd class="tabular font-medium text-ink">@montant($budgetSummary['revised'])</dd></div>
                    <div class="flex items-center justify-between"><dt class="text-muted">Engagements de la ligne</dt><dd class="tabular text-ink">@montant($budgetSummary['engaged_line'])</dd></div>
                    <div class="flex items-center justify-between"><dt class="text-muted">Déjà réservé</dt><dd class="tabular text-warning-700">@montant($budgetSummary['reserved'])</dd></div>
                    <div class="flex items-center justify-between"><dt class="text-muted">Disponible avant</dt><dd class="tabular font-medium text-success-700">@montant($budgetSummary['dispo_avant'])</dd></div>
                    <div class="flex items-center justify-between border-t border-border pt-2"><dt class="text-muted">Montant demandé (besoin)</dt><dd class="tabular text-ink">@montant($budgetSummary['demande'])</dd></div>
                    <div class="flex items-center justify-between"><dt class="text-muted">Montant à engager</dt><dd class="tabular font-medium text-primary-700">@montant($budgetSummary['engaged'])</dd></div>
                    <div class="flex items-center justify-between border-t border-border pt-2">
                        <dt class="font-semibold {{ $budgetSummary['overrun'] ? 'text-danger-600' : 'text-success-700' }}">Disponible après</dt>
                        <dd class="tabular font-bold {{ $budgetSummary['overrun'] ? 'text-danger-600' : 'text-success-700' }}">@montant($budgetSummary['dispo_apres'])</dd>
                    </div>
                    <div class="flex items-center justify-between"><dt class="text-muted">Taux d'engagement</dt><dd class="tabular text-ink">{{ \App\Support\Format::percent($budgetSummary['rate'], 1) }}</dd></div>
                </dl>
                @if ($budgetSummary['overrun'])
                    <p class="mt-3 flex items-center gap-1 rounded-lg bg-danger-50 px-3 py-2 text-xs text-danger-600">
                        <x-icon name="x-circle" class="h-4 w-4 shrink-0" /> Le montant à engager dépasse le disponible avant engagement.
                    </p>
                @endif
            </x-card>

            {{-- Engagements du même besoin (partiels / complémentaires) + solde restant à engager. --}}
            @if ($relatedCommitments->isNotEmpty() || $remainingToCommit > 0.0001)
                <x-card title="Engagements du besoin">
                    <dl class="space-y-2 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-muted">Cet engagement
                                <span class="text-xs text-muted">({{ ['initial' => 'initial', 'partial' => 'partiel', 'complement' => 'complémentaire'][$commitment->engagement_kind] ?? $commitment->engagement_kind }})</span>
                            </dt>
                            <dd class="tabular font-medium text-ink">@montant($commitment->netEngagedAmount())</dd>
                        </div>
                        @foreach ($relatedCommitments as $rc)
                            <div class="flex items-center justify-between">
                                <dt class="text-muted">
                                    <a href="{{ route('depense.engagements.show', $rc->id) }}" class="text-primary-600 hover:underline">{{ $rc->reference }}</a>
                                    <span class="text-xs text-muted">({{ ['initial' => 'initial', 'partial' => 'partiel', 'complement' => 'complém.'][$rc->engagement_kind] ?? $rc->engagement_kind }})</span>
                                </dt>
                                <dd class="tabular text-ink">@montant($rc->total_amount - $rc->reduced_amount)</dd>
                            </div>
                        @endforeach
                        <div class="flex items-center justify-between border-t border-border pt-2">
                            <dt class="font-semibold {{ $remainingToCommit > 0.0001 ? 'text-warning-700' : 'text-success-700' }}">Reste à engager</dt>
                            <dd class="tabular font-bold {{ $remainingToCommit > 0.0001 ? 'text-warning-700' : 'text-success-700' }}">@montant($remainingToCommit)</dd>
                        </div>
                    </dl>
                </x-card>
            @endif

            <x-info-box title="À savoir">
                @if ($step === 1)
                    Vérifiez les informations générales de l'engagement (besoin, tiers, montant) avant de procéder à la réservation budgétaire.
                @elseif ($step === 2)
                    La réservation immobilise les crédits sur les lignes budgétaires concernées. Elle conditionne l'engagement juridique.
                @elseif ($step === 3)
                    Rattachez l'engagement à un contrat existant ou créez le contrat correspondant pour matérialiser l'engagement juridique.
                @elseif ($step === 4)
                    La validation comptable génère les écritures d'engagement dans la comptabilité budgétaire.
                @else
                    Le visa finalise l'engagement et rend disponible le certificat d'engagement. Une fois visé, il ne peut plus être modifié.
                @endif
            </x-info-box>
        </div>
    </div>
</div>
