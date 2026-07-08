<div>
    <x-page-header
        title="{{ $need->reference }}"
        description="{{ $need->subject }}"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense'],
            ['label' => 'Expression de besoins', 'url' => route('depense.besoins')],
            ['label' => $need->reference],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow-left" :href="route('depense.besoins')">Retour à la liste</x-button>
            <x-button variant="secondary" icon="printer" :href="route('depense.besoins.pdf', $need)">Fiche PDF</x-button>

            @if (in_array($need->status, ['draft', 'returned']))
                @can('needs.update')
                    <x-button variant="secondary" icon="pencil" :href="route('depense.besoins.edit', $need)">Modifier</x-button>
                    <x-button variant="success" icon="check" wire:click="submit" wire:confirm="Soumettre ce besoin pour validation ?">
                        Soumettre
                    </x-button>
                    <x-button variant="ghost" icon="x-circle" wire:click="cancel" wire:confirm="Annuler définitivement ce besoin ?">
                        Annuler
                    </x-button>
                @endcan
            @endif

            @if ($canTakeReview)
                <x-button variant="secondary" icon="eye" wire:click="review" wire:confirm="Prendre ce besoin en revue (niveau 1) ?">
                    Prendre en revue
                </x-button>
            @endif

            @if ($canFinalApprove)
                <x-button variant="success" icon="check-circle" wire:click="approve" wire:confirm="{{ $need->status === 'submitted' ? 'Valider directement au niveau N2 (validation finale) ?' : 'Approuver ce besoin (validation finale) ?' }}">
                    {{ $need->status === 'submitted' ? 'Valider (N2 direct)' : 'Approuver' }}
                </x-button>
            @endif

            @if ($canRejectOrReturn)
                <x-button variant="secondary" icon="arrow-left" wire:click="openReason('return')">
                    Retourner
                </x-button>
                <x-button variant="danger-outline" icon="x-circle" wire:click="openReason('reject')">
                    Rejeter
                </x-button>
            @endif

            @if ($need->current_version_no > 1)
                @can('needs.compare-versions')
                    <x-button variant="secondary" icon="scale" :href="route('depense.besoins.compare', $need)">Comparer les versions</x-button>
                @endcan
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box>
        </div>
    @endif

    @if (session('error'))
        <div class="mb-4">
            <x-alert variant="danger" title="Action impossible">{{ session('error') }}</x-alert>
        </div>
    @endif

    @error('sod')
        <div class="mb-4">
            <x-alert variant="danger" title="Séparation des fonctions">{{ $message }}</x-alert>
        </div>
    @enderror

    @if ($viewerIsRequester && in_array($need->status, ['submitted', 'in_review']) && ! $canTakeReview && ! $canFinalApprove && ! $canRejectOrReturn)
        <div class="mb-4">
            <x-alert variant="info" title="En attente de validation">
                Votre expression de besoins est en attente de validation par un responsable habilité (N1 ou N2 selon le circuit applicable).
            </x-alert>
        </div>
    @endif

    @if ($viewerIsRequester && ($canTakeReview || $canFinalApprove))
        <div class="mb-4">
            <x-alert variant="info" title="Validation en votre qualité de responsable">
                En tant que responsable hiérarchique habilité, vous pouvez valider cette expression de besoins même si vous en êtes le demandeur.
            </x-alert>
        </div>
    @endif

    @if ($viewerIsReviewer && $need->status === 'in_review')
        <div class="mb-4">
            <x-alert variant="info" title="Validation finale">
                Vous avez déjà pris en charge la revue de niveau 1. Un autre acteur habilité doit effectuer la validation finale (N2).
            </x-alert>
        </div>
    @endif

    <div class="mb-6 overflow-x-auto">
        <x-wizard-stepper :steps="$steps" :current="$step" class="mb-0 min-w-max" />
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- Colonne principale : contenu de l'étape courante --}}
        <div class="space-y-4 lg:col-span-2">
            @if ($step === 1)
                {{-- Étape 1 — Identification --}}
                <x-card title="Étape 1 — Identification" accent>
                    <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Référence</dt>
                            <dd class="mt-1 text-sm font-semibold text-ink">{{ $need->reference }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Exercice</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $need->exercise?->label ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Structure</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $need->organizationUnit?->label ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Demandeur</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $need->requester?->display_name ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Type de besoin</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $need->need_type ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Priorité</dt>
                            <dd class="mt-1">
                                @if ($need->priority)
                                    <x-badge-type :type="$need->priority" />
                                @else
                                    <span class="text-sm text-muted-soft">—</span>
                                @endif
                            </dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Objet</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $need->subject }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Statut</dt>
                            <dd class="mt-1"><x-badge-statut :status="$need->status" /></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Montant estimé</dt>
                            <dd class="mt-1 text-base font-bold text-ink">@montant($need->estimated_amount)</dd>
                        </div>
                    </dl>
                </x-card>
            @elseif ($step === 2)
                {{-- Étape 2 — Rattachement PAP & cadre RBM (dérivé de l'imputation, Lot 4). --}}
                @php $pa = $need->papAlignment(); @endphp
                <x-card title="Étape 2 — Rattachement PAP & cadre de résultats" accent>
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        @if ($pa)
                            <x-badge :variant="$pa->color()">{{ $pa->label() }}</x-badge>
                        @endif
                        <span class="text-sm text-muted">
                            @if ($pa?->value === 'aligned')
                                Besoin adossé au Plan d'Actions Prioritaires.
                            @elseif ($pa?->value === 'mixed')
                                Imputations mixtes : une partie PAP, une partie hors-PAP.
                            @else
                                Besoin hors PAP (budget par nature).
                            @endif
                        </span>
                    </div>

                    @if ($need->papItem?->rbmNode)
                        @php $node = $need->papItem->rbmNode; @endphp
                        <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                            @if ($node->parent)
                                <div class="sm:col-span-2">
                                    <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Résultat / axe parent</dt>
                                    <dd class="mt-1 text-sm text-ink">{{ $node->parent->code }} — {{ $node->parent->label }}</dd>
                                </div>
                            @endif
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Activité PAP</dt>
                                <dd class="mt-1 text-sm font-semibold text-ink">{{ $node->code }} — {{ $node->label }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Coût planifié (PAP)</dt>
                                <dd class="mt-1 text-sm text-ink">@montant($need->papItem->planned_cost)</dd>
                            </div>
                        </dl>

                        @if ($node->indicators->isNotEmpty())
                            <div class="mt-4">
                                <p class="mb-2 text-xs font-medium uppercase tracking-wide text-muted-soft">Indicateurs de résultat</p>
                                <ul class="space-y-1">
                                    @foreach ($node->indicators as $indicator)
                                        <li class="flex items-center gap-2 text-sm text-ink">
                                            <x-icon name="chart" class="h-4 w-4 text-muted-soft" />
                                            <span>{{ $indicator->code }} — {{ $indicator->label }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @elseif ($pa?->value === 'aligned')
                        <p class="text-sm text-muted">Besoin PAP réparti sur plusieurs activités — voir le détail des lignes.</p>
                    @endif
                </x-card>
            @elseif ($step === 3)
                {{-- Étape 3 — Imputation budgétaire --}}
                @php $imputations = $need->lines->map(fn ($l) => $l->budgetLine ?? $need->budgetLine)->filter()->unique('id'); @endphp
                <x-card title="Étape 3 — Imputation budgétaire" accent>
                    <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Imputation d'en-tête</dt>
                            <dd class="mt-1 text-sm font-semibold text-ink">
                                {{ $need->budgetLine?->code ?? '—' }}
                                <span class="font-normal text-muted">{{ $need->budgetLine?->label }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Devise</dt>
                            <dd class="mt-1 text-sm text-ink">{{ $need->currency?->code ?? '—' }}</dd>
                        </div>
                    </dl>

                    @if ($imputations->count() > 1)
                        <div class="mt-4">
                            <p class="mb-2 text-xs font-medium uppercase tracking-wide text-muted-soft">Imputations distinctes utilisées par les lignes</p>
                            <ul class="space-y-1">
                                @foreach ($imputations as $bl)
                                    <li class="flex items-center gap-2 text-sm text-ink">
                                        <x-icon name="wallet" class="h-4 w-4 text-muted-soft" />
                                        <span>{{ $bl->code }} — {{ $bl->label }}</span>
                                        @if ($bl->pap_item_id)
                                            <x-badge variant="violet">PAP</x-badge>
                                        @else
                                            <x-badge variant="info">Hors-PAP</x-badge>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </x-card>
            @elseif ($step === 4)
                {{-- Étape 4 — Lignes de besoin --}}
                <x-card title="Étape 4 — Lignes de besoin" accent :padding="false">
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead>
                                <tr>
                                    <th>Description</th>
                                    <th>Unité</th>
                                    <th>Imputation</th>
                                    <th class="num">Quantité</th>
                                    <th class="num">Prix unitaire</th>
                                    <th class="num">Montant estimé</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($need->lines as $line)
                                    <tr wire:key="line-{{ $line->id }}">
                                        <td class="text-ink">{{ $line->description }}</td>
                                        <td class="text-muted">{{ $line->unit_of_measure ?: '—' }}</td>
                                        <td class="text-muted">{{ $line->budgetLine?->code ?? $need->budgetLine?->code ?? '—' }}</td>
                                        <td class="num">{{ $line->quantity }}</td>
                                        <td class="num">@montant($line->unit_price)</td>
                                        <td class="num font-medium">@montant($line->estimated_amount)</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="p-0!">
                                            <x-empty-state icon="document" title="Aucune ligne de besoin"
                                                description="Ce besoin ne comporte encore aucune ligne détaillée." />
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if ($need->lines->isNotEmpty())
                                <tfoot>
                                    <tr class="total-row">
                                        <td colspan="5" class="text-right font-semibold text-ink">Total estimé</td>
                                        <td class="num font-bold text-ink">@montant($need->estimated_amount)</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </x-card>
            @elseif ($step === 5)
                {{-- Étape 5 — Synthèse financière --}}
                <x-card title="Étape 5 — Synthèse financière" accent>
                    <div class="mb-4 rounded-lg border border-border bg-canvas-subtle px-4 py-3">
                        <p class="text-xs font-medium uppercase tracking-wide text-muted-soft">Montant total estimé</p>
                        <p class="mt-0.5 text-xl font-bold text-ink">@montant($need->estimated_amount)</p>
                        <p class="mt-1 text-xs italic text-muted">{{ \App\Support\Format::enLettres($need->estimated_amount) }}</p>
                    </div>

                    <p class="mb-2 text-xs font-medium uppercase tracking-wide text-muted-soft">Répartition par rattachement</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-lg border border-border p-3">
                            <x-badge variant="violet">PAP</x-badge>
                            <p class="mt-2 text-lg font-bold text-ink">@montant($papAmount)</p>
                        </div>
                        <div class="rounded-lg border border-border p-3">
                            <x-badge variant="info">Hors-PAP</x-badge>
                            <p class="mt-2 text-lg font-bold text-ink">@montant($horsPapAmount)</p>
                        </div>
                    </div>
                    <p class="mt-3 text-sm text-muted">{{ $need->lines->count() }} ligne(s) · calcul serveur (quantité × prix unitaire).</p>
                </x-card>
            @elseif ($step === 6)
                {{-- Étape 6 — Justification & opportunité --}}
                <x-card title="Étape 6 — Justification & opportunité" accent>
                    <dl class="space-y-4">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Priorité</dt>
                            <dd class="mt-1">
                                @if ($need->priority)<x-badge-type :type="$need->priority" />@else <span class="text-sm text-muted-soft">—</span>@endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-soft">Justification</dt>
                            <dd class="mt-1 whitespace-pre-line text-sm text-ink-soft">{{ $need->justification ?: 'Aucune justification renseignée.' }}</dd>
                        </div>
                    </dl>
                </x-card>
            @elseif ($step === 7)
                {{-- Étape 7 — Pièces jointes (GED) --}}
                @livewire('shared.document-attachments', ['entityType' => 'Need', 'entityId' => $need->id], key('docs-'.$need->id))
            @elseif ($step === 8)
                {{-- Étape 8 — Circuit de validation & historique des statuts --}}
                <x-card title="Étape 8 — Circuit de validation" accent :padding="false">
                    @if ($validationCircuit['circuit_label'] ?? null)
                        <div class="border-b border-border px-4 py-3">
                            <p class="mb-1 text-xs font-medium uppercase tracking-wide text-muted-soft">Circuit paramétré</p>
                            <p class="text-sm font-medium text-ink">{{ $validationCircuit['circuit_label'] }}</p>
                            @if ($validationCircuit['root_code'] ?? null)
                                <p class="text-xs text-muted">Structure : {{ $validationCircuit['root_code'] }}</p>
                            @endif
                        </div>
                    @endif
                    @if ($assignedN1 || $assignedN2)
                        <div class="border-b border-border px-4 py-3">
                            <p class="mb-2 text-xs font-medium uppercase tracking-wide text-muted-soft">Validateurs assignés</p>
                            <dl class="grid gap-2 text-sm sm:grid-cols-2">
                                <div>
                                    <dt class="text-muted">N1 — Revue hiérarchique</dt>
                                    <dd class="font-medium text-ink">{{ $assignedN1?->display_name ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-muted">N2 — Validation finale</dt>
                                    <dd class="font-medium text-ink">{{ $assignedN2?->display_name ?? '—' }}</dd>
                                </div>
                            </dl>
                        </div>
                    @endif
                    @if ($validationLogs->isNotEmpty())
                        <div class="border-b border-border px-4 py-3">
                            <p class="mb-2 text-xs font-medium uppercase tracking-wide text-muted-soft">Journal de validation</p>
                            <div class="overflow-x-auto">
                                <table class="gb-table text-sm">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Niveau</th>
                                            <th>Valideur</th>
                                            <th>Mode</th>
                                            <th>Décision</th>
                                            <th>Observations</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($validationLogs as $log)
                                            <tr wire:key="vlog-{{ $log->id }}">
                                                <td class="whitespace-nowrap text-muted">{{ \App\Support\Format::dateHeureFr($log->validated_at) }}</td>
                                                <td>{{ strtoupper($log->level) }}</td>
                                                <td>{{ $log->user?->display_name ?? '—' }}</td>
                                                <td class="text-muted">{{ $log->authorization_mode }}</td>
                                                <td>{{ $log->decision }}</td>
                                                <td class="max-w-xs truncate" title="{{ $log->observations }}">{{ $log->observations ?: '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                    @if ($spawnedCommitment)
                        <div class="border-b border-border px-4 py-3">
                            <p class="mb-1 text-xs font-medium uppercase tracking-wide text-muted-soft">Engagement généré</p>
                            <a href="{{ route('depense.engagements.show', $spawnedCommitment) }}" class="text-sm font-medium text-primary-700 hover:underline">
                                {{ $spawnedCommitment->reference }} — {{ \App\Enums\CommitmentStatus::tryFrom($spawnedCommitment->status)?->label() ?? $spawnedCommitment->status }}
                            </a>
                        </div>
                    @endif
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Transition</th>
                                    <th>Acteur</th>
                                    <th>Motif</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($history as $h)
                                    <tr wire:key="hist-{{ $h->id }}">
                                        <td class="whitespace-nowrap text-muted">{{ \App\Support\Format::dateHeureFr($h->changed_at) }}</td>
                                        <td>
                                            <span class="text-muted">{{ $h->old_status ?? '—' }}</span>
                                            <span class="text-muted-soft">→</span>
                                            <x-badge-statut :status="$h->new_status" />
                                        </td>
                                        <td class="text-ink">{{ $h->changedByUser?->display_name ?? '—' }}</td>
                                        <td class="max-w-xs truncate text-muted" title="{{ $h->reason }}">{{ $h->reason ?: '—' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="p-0!">
                                            <x-empty-state icon="flow" title="Aucun mouvement" description="Aucune transition de statut n'a encore été enregistrée." />
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-card>
            @else
                {{-- Étape 9 — Soumission & décision --}}
                <x-card title="Étape 9 — Soumission & décision" accent>
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-canvas-subtle px-4 py-3">
                        <div>
                            <p class="text-xs font-medium uppercase tracking-wide text-muted-soft">Montant total estimé</p>
                            <p class="mt-0.5 text-lg font-bold text-ink">@montant($need->estimated_amount)</p>
                        </div>
                        <x-badge-statut :status="$need->status" />
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @if (in_array($need->status, ['draft', 'returned']))
                            @can('needs.update')
                                <x-button variant="success" icon="check" wire:click="submit" wire:confirm="Soumettre ce besoin pour validation ?">
                                    Soumettre le besoin
                                </x-button>
                                <x-button variant="ghost" icon="x-circle" wire:click="cancel" wire:confirm="Annuler définitivement ce besoin ?">
                                    Annuler le besoin
                                </x-button>
                            @endcan
                        @endif

                        @if ($canTakeReview)
                            <x-button variant="secondary" icon="eye" wire:click="review" wire:confirm="Prendre ce besoin en revue (niveau 1) ?">
                                Prendre en revue
                            </x-button>
                        @endif

                        @if ($canFinalApprove)
                            <x-button variant="success" icon="check-circle" wire:click="approve" wire:confirm="{{ $need->status === 'submitted' ? 'Valider directement au niveau N2 (validation finale) ?' : 'Approuver ce besoin (validation finale) ?' }}">
                                {{ $need->status === 'submitted' ? 'Valider (N2 direct)' : 'Approuver' }}
                            </x-button>
                        @endif

                        @if ($canRejectOrReturn)
                            <x-button variant="secondary" icon="arrow-left" wire:click="openReason('return')">
                                Retourner pour correction
                            </x-button>
                            @can('needs.request-complement')
                                <x-button variant="secondary" icon="document" wire:click="openReason('complement')">
                                    Demander un complément
                                </x-button>
                            @endcan
                            <x-button variant="danger-outline" icon="x-circle" wire:click="openReason('reject')">
                                Rejeter
                            </x-button>
                        @endif

                        {{-- Le demandeur corrige un besoin retourné / en attente de complément. --}}
                        @if (in_array($need->status, ['returned', 'awaiting_completion']))
                            @can('needs.correct-returned')
                                <x-button variant="primary" icon="pencil" :href="route('depense.besoins.correct', $need)">
                                    Corriger le besoin
                                </x-button>
                            @endcan
                        @endif

                        {{-- Besoin validé/aval : la modification passe par une analyse d'impact + révision. --}}
                        @if (in_array($need->status, ['approved', 'reserved', 'transformed', 'closed']))
                            <x-button variant="secondary" icon="scale" :href="route('depense.besoins.impact', $need)">
                                Analyse d'impact
                            </x-button>
                            @can('needs.request-revision')
                                <x-button variant="primary" icon="pencil" :href="route('depense.besoins.revise', $need)">
                                    Réviser
                                </x-button>
                            @endcan
                        @endif

                        {{-- Révision en cours ou en attente d'autorisation. --}}
                        @if (in_array($need->status, ['under_revision']))
                            <x-button variant="primary" icon="pencil" :href="route('depense.besoins.revise', $need)">
                                Poursuivre la révision
                            </x-button>
                        @endif

                        {{-- Réouverture exceptionnelle d'un besoin annulé/rejeté/clôturé. --}}
                        @if (in_array($need->status, ['cancelled', 'rejected', 'closed']))
                            @can('needs.reopen')
                                <x-button variant="secondary" icon="refresh" wire:click="openReopen">
                                    Rouvrir (exceptionnel)
                                </x-button>
                            @endcan
                        @endif

                        @if (! in_array($need->status, ['draft', 'returned', 'awaiting_completion', 'submitted', 'in_review', 'approved', 'reserved', 'transformed', 'closed', 'under_revision']))
                            <p class="text-sm text-muted">Aucune action de validation disponible pour ce statut.</p>
                        @endif
                    </div>

                    @php($isCorrectionFlow = in_array($reasonAction, ['return', 'complement'], true))
                    <x-modal :feedback="$modalFeedback ?? null" :show="$showReasonModal" close="$set('showReasonModal', false)"
                        :title="match($reasonAction) { 'reject' => 'Rejeter le besoin', 'complement' => 'Demander un complément', default => 'Retourner pour correction' }" size="lg">
                        <div class="space-y-4">
                            <p class="text-sm text-muted">
                                {{ match($reasonAction) {
                                    'reject' => 'Ce rejet est définitif. Précisez le motif communiqué au demandeur.',
                                    'complement' => 'Le besoin passe en attente de complément. Précisez les éléments manquants.',
                                    default => 'Le besoin repart au demandeur pour correction. Précisez ce qui doit être corrigé.',
                                } }}
                            </p>
                            <x-form.textarea label="Motif" name="reasonText" rows="3" required wire:model="reasonText"
                                placeholder="Motif obligatoire (min. 3 caractères)" />

                            @if ($isCorrectionFlow)
                                <div>
                                    <p class="mb-1.5 text-[13px] font-medium text-muted">Champs à corriger (déverrouillage ciblé — aucun coché = tous)</p>
                                    <div class="grid gap-1.5 sm:grid-cols-2">
                                        @foreach ($correctableFields as $key => $label)
                                            <label class="inline-flex items-center gap-2 text-sm">
                                                <input type="checkbox" value="{{ $key }}" wire:model="returnFields" class="rounded border-border" />
                                                {{ $label }}
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <x-form.input type="date" label="Délai de correction" name="correctionDueDate" wire:model="correctionDueDate" />
                                    <x-form.select label="Priorité" name="correctionPriority" wire:model="correctionPriority">
                                        <option value="low">Faible</option>
                                        <option value="medium">Moyenne</option>
                                        <option value="high">Élevée</option>
                                        <option value="critical">Critique</option>
                                    </x-form.select>
                                </div>
                            @endif
                        </div>
                        <x-slot:footer>
                            <x-button variant="secondary" wire:click="$set('showReasonModal', false)">Annuler</x-button>
                            <x-button :variant="$reasonAction === 'reject' ? 'danger' : 'primary'" wire:click="confirmReason" icon="check">
                                Confirmer
                            </x-button>
                        </x-slot:footer>
                    </x-modal>

                    {{-- Réouverture exceptionnelle : motif + référence d'autorisation obligatoires. --}}
                    <x-modal :feedback="$modalFeedback ?? null" :show="$showReopenModal" close="$set('showReopenModal', false)" title="Réouverture exceptionnelle" size="md">
                        <div class="space-y-4">
                            <p class="text-sm text-muted">Opération exceptionnelle : le besoin repasse en brouillon. La version antérieure est conservée. Motif et autorisation formelle obligatoires.</p>
                            <x-form.textarea label="Motif de réouverture" name="reopenReason" rows="3" required wire:model="reopenReason" />
                            <x-form.input label="Référence d'autorisation" name="reopenAuthRef" required wire:model="reopenAuthRef" placeholder="N° de décision / note d'autorisation" />
                        </div>
                        <x-slot:footer>
                            <x-button variant="secondary" wire:click="$set('showReopenModal', false)">Annuler</x-button>
                            <x-button variant="primary" icon="refresh" wire:click="reopen">Rouvrir</x-button>
                        </x-slot:footer>
                    </x-modal>
                </x-card>
            @endif

            {{-- Pied d'étape : navigation --}}
            <div class="flex items-center justify-between">
                @if ($step > 1)
                    <x-button variant="secondary" icon="chevron-left" wire:click="goToStep({{ $step - 1 }})">Précédent</x-button>
                @else
                    <span></span>
                @endif

                @if ($step < 9)
                    <x-button variant="primary" icon-trailing="chevron-right" wire:click="goToStep({{ $step + 1 }})">Suivant</x-button>
                @endif
            </div>
        </div>

        {{-- Colonne latérale : circuit de validation + aide contextuelle --}}
        <div class="space-y-4">
            <x-workflow-timeline :entity="$need" />

            <x-info-box title="À savoir">
                @switch($step)
                    @case(1) Vérifiez l'identification du besoin (structure, demandeur, type) avant de poursuivre. @break
                    @case(2) Le rattachement PAP est déduit de l'imputation : une ligne PAP porte une activité du Plan d'Actions Prioritaires. @break
                    @case(3) L'imputation d'en-tête s'applique par défaut ; chaque ligne peut être imputée sur une autre ligne budgétaire. @break
                    @case(4) Chaque ligne détaille un poste. Le total estimé correspond à la somme des lignes (calcul serveur). @break
                    @case(5) Synthèse des montants et répartition PAP / hors-PAP, cohérente avec la consolidation budgétaire. @break
                    @case(6) La justification motive l'opportunité de la dépense pour l'instruction. @break
                    @case(7) Joignez les pièces justificatives (devis, cahier des charges). Le versionnage est immuable. @break
                    @case(8) Le circuit retrace chaque transition de statut et son auteur (piste d'audit). @break
                    @default La soumission transmet le besoin dans le circuit. La séparation des fonctions s'applique (le demandeur ne valide pas).
                @endswitch
            </x-info-box>
        </div>
    </div>
</div>
