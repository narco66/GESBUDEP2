<div>
    @php
        $typeLabels = ['goods' => 'Biens', 'services' => 'Services', 'works' => 'Travaux', 'training' => 'Formation'];
        $priorityLabels = ['low' => 'Faible', 'medium' => 'Moyenne', 'high' => 'Haute', 'critical' => 'Critique'];
        $steps = ['Informations générales', 'Rattachement & imputation', 'Lignes de besoin', 'Observations & soumission'];
    @endphp

    <x-page-header
        :title="$editingId ? 'Modifier l\'expression de besoin' : 'Nouvelle expression de besoin'"
        description="Renseignez le dossier étape par étape ; le récapitulatif à droite se met à jour en temps réel."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense'],
            ['label' => 'Expression de besoins', 'url' => route('depense.besoins')],
            ['label' => $editingId ? 'Modification' : 'Nouvelle'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="ghost" icon="arrow-left" :href="route('depense.besoins')" wire:navigate>Revenir à la liste</x-button>
            @if ($editingId)
                <x-button variant="ghost" icon="clipboard" :href="route('depense.besoins.create', ['duplicate' => $editingId])" wire:navigate>Dupliquer</x-button>
                @can('deleteDraft', \App\Models\Need::find($editingId))
                    <x-button variant="danger" icon="trash" wire:click="deleteDraft" wire:confirm="Supprimer définitivement ce brouillon ?">Supprimer</x-button>
                @endcan
            @endif
            <x-button variant="secondary" icon="eye" wire:click="preview">Prévisualiser</x-button>
            <x-button variant="secondary" icon="document" wire:click="saveDraft" wire:loading.attr="disabled" wire:target="saveDraft">
                <span wire:loading.remove wire:target="saveDraft">Enregistrer le brouillon</span>
                <span wire:loading wire:target="saveDraft">Enregistrement…</span>
            </x-button>
            <x-button variant="success" icon="check-circle" wire:click="submitForValidation"
                wire:confirm="Soumettre définitivement ce besoin pour validation ?" wire:loading.attr="disabled" wire:target="submitForValidation">
                Soumettre pour validation
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('error'))
        <div class="mb-4"><x-alert variant="danger" dismissible>{{ session('error') }}</x-alert></div>
    @endif
    @if (session('success'))
        <div class="mb-4"><x-alert variant="success" dismissible>{{ session('success') }}</x-alert></div>
    @endif

    <div class="mb-6 overflow-x-auto">
        <x-wizard-stepper :steps="$steps" :current="$step" class="mb-0 min-w-max" />
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        {{-- ============================ COLONNE PRINCIPALE ============================ --}}
        <div class="space-y-4 lg:col-span-2">
            {{-- ---------------------- ÉTAPE 1 — INFOS GÉNÉRALES ---------------------- --}}
            @if ($step === 1)
                <x-card title="Étape 1 — Informations générales" accent>
                    <div class="space-y-5">
                        <x-form.section title="Service ou structure demandeuse" :cols="2">
                            <x-form.select label="Structure demandeuse" name="organization_unit_id" required wire:model.live="organization_unit_id" placeholder="— Sélectionner une structure —">
                                @foreach ($orgUnits as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->code }} — {{ $unit->short_label ?? $unit->label }}</option>
                                @endforeach
                            </x-form.select>
                            <x-form.input label="Bénéficiaire / unité concernée" name="beneficiary" wire:model.blur="beneficiary"
                                help="Facultatif : service ou personne destinataire du besoin." />
                        </x-form.section>

                        <x-form.section title="Cadrage du besoin" :cols="3">
                            <x-form.field label="Exercice budgétaire" help="Exercice courant (non modifiable).">
                                <input type="text" class="gb-input bg-canvas-subtle" value="{{ $exercise?->label ?? '—' }}" disabled readonly>
                            </x-form.field>
                            <x-form.select label="Type de besoin" name="need_type" required wire:model.live="need_type">
                                @foreach ($typeLabels as $val => $lbl)
                                    <option value="{{ $val }}">{{ $lbl }}</option>
                                @endforeach
                            </x-form.select>
                            <x-form.select label="Niveau de priorité" name="priority" required wire:model.live="priority">
                                @foreach ($priorityLabels as $val => $lbl)
                                    <option value="{{ $val }}">{{ $lbl }}</option>
                                @endforeach
                            </x-form.select>
                        </x-form.section>

                        <x-form.section title="Objet & échéance" :cols="1">
                            <x-form.input label="Objet du besoin" name="subject" required wire:model.blur="subject"
                                placeholder="Ex. : Acquisition d'équipements informatiques pour la DSI" />
                            <x-form.date label="Date souhaitée de mise à disposition" name="desired_date" wire:model.blur="desired_date"
                                help="Date à laquelle le besoin devrait idéalement être satisfait." />
                        </x-form.section>
                    </div>
                </x-card>
            @endif

            {{-- ---------------------- ÉTAPE 2 — RATTACHEMENT & IMPUTATION ---------------------- --}}
            @if ($step === 2)
                <x-card title="Étape 2 — Rattachement budgétaire & PAP" accent>
                    <div class="space-y-5">
                        <x-form.section title="Imputation budgétaire d'en-tête" :cols="1"
                            description="Ligne budgétaire par défaut du besoin ; chaque ligne de détail pourra être imputée différemment.">
                            <x-form.select label="Ligne budgétaire" name="budget_line_id" wire:model.live="budget_line_id" placeholder="— Sélectionner une ligne budgétaire —">
                                @foreach ($budgetLines as $bl)
                                    <option value="{{ $bl->id }}">{{ $bl->code }} — {{ $bl->label }}</option>
                                @endforeach
                            </x-form.select>
                        </x-form.section>

                        @if ($headerLine)
                            <x-form.section title="Références dérivées" :cols="2">
                                <x-form.field label="Nature économique">
                                    <input type="text" class="gb-input bg-canvas-subtle" disabled
                                        value="{{ $headerLine->economicItem ? $headerLine->economicItem->code.' — '.$headerLine->economicItem->label : '—' }}">
                                </x-form.field>
                                <x-form.field label="Source de financement">
                                    <input type="text" class="gb-input bg-canvas-subtle" disabled value="{{ $headerLine->fundingSource?->label ?? '—' }}">
                                </x-form.field>
                            </x-form.section>
                        @endif

                        {{-- Comportement conditionnel PAP / hors-PAP --}}
                        <div>
                            <h3 class="mb-2 text-[13px] font-semibold uppercase tracking-wide text-primary-900">Rattachement au PAP</h3>
                            @if ($papStatus === 'aligned')
                                <div class="rounded-lg border border-violet-200 bg-violet-50/60 p-4">
                                    <div class="mb-2 flex items-center gap-2"><x-badge variant="violet">PAP</x-badge>
                                        <span class="text-sm text-ink">Besoin adossé au Plan d'Actions Prioritaires.</span></div>
                                    @if ($papItem?->rbmNode)
                                        <dl class="grid gap-x-6 gap-y-2 sm:grid-cols-2">
                                            @if ($papItem->rbmNode->parent)
                                                <div class="sm:col-span-2"><dt class="text-xs text-muted-soft">Résultat / axe</dt>
                                                    <dd class="text-sm text-ink">{{ $papItem->rbmNode->parent->code }} — {{ $papItem->rbmNode->parent->label }}</dd></div>
                                            @endif
                                            <div class="sm:col-span-2"><dt class="text-xs text-muted-soft">Activité PAP</dt>
                                                <dd class="text-sm font-semibold text-ink">{{ $papItem->rbmNode->code }} — {{ $papItem->rbmNode->label }}</dd></div>
                                            @if ($papItem->rbmNode->indicators->isNotEmpty())
                                                <div class="sm:col-span-2"><dt class="text-xs text-muted-soft">Indicateurs</dt>
                                                    <dd class="text-sm text-ink">
                                                        <ul class="list-disc pl-4">@foreach ($papItem->rbmNode->indicators as $ind)<li>{{ $ind->code }} — {{ $ind->label }}</li>@endforeach</ul>
                                                    </dd></div>
                                            @endif
                                        </dl>
                                    @else
                                        <p class="text-sm text-muted">Rattachement PAP réparti sur plusieurs activités (voir le détail des lignes).</p>
                                    @endif
                                </div>
                            @elseif ($papStatus === 'mixed')
                                <div class="rounded-lg border border-amber-200 bg-amber-50/60 p-4 text-sm text-ink">
                                    <x-badge variant="amber">Mixte</x-badge>
                                    <span class="ml-2">Imputations mixtes PAP et hors-PAP. Vérifiez la cohérence des rattachements par ligne.</span>
                                </div>
                            @elseif ($papStatus === 'off_pap')
                                <div class="rounded-lg border border-info-200 bg-info-50 p-4 text-sm text-info-700">
                                    <x-badge variant="info">Hors-PAP</x-badge>
                                    <span class="ml-2">Besoin hors PAP (budget par nature) : une justification spécifique est requise pour la soumission.</span>
                                </div>
                            @else
                                <p class="text-sm text-muted-soft">Sélectionnez une ligne budgétaire pour déterminer le rattachement PAP.</p>
                            @endif
                        </div>

                        <x-form.section title="Objet & justification" :cols="1">
                            <x-form.textarea label="Justification du besoin" name="justification" rows="4" wire:model.blur="justification"
                                :required="$papStatus === 'off_pap'"
                                help="Motivez l'opportunité de la dépense. Obligatoire pour un besoin hors-PAP." />
                        </x-form.section>

                        @if ($headerBalances)
                            <div>
                                <h3 class="mb-2 text-[13px] font-semibold uppercase tracking-wide text-primary-900">Disponibilité de l'imputation d'en-tête</h3>
                                <div class="grid gap-3 sm:grid-cols-4">
                                    <div class="rounded-lg border border-border p-3"><p class="text-xs text-muted-soft">Budget initial</p><p class="mt-1 num font-semibold text-ink">{{ \App\Support\Format::money($headerLine->allocation?->original_amount ?? 0) }}</p></div>
                                    <div class="rounded-lg border border-border p-3"><p class="text-xs text-muted-soft">Budget révisé</p><p class="mt-1 num font-semibold text-ink">{{ \App\Support\Format::money($headerBalances['revised']) }}</p></div>
                                    <div class="rounded-lg border border-border p-3"><p class="text-xs text-muted-soft">Déjà engagé</p><p class="mt-1 num font-semibold text-ink">{{ \App\Support\Format::money($headerBalances['engaged']) }}</p></div>
                                    <div class="rounded-lg border border-success-200 bg-success-50/50 p-3"><p class="text-xs text-muted-soft">Crédits disponibles</p><p class="mt-1 num font-bold text-success-700">{{ \App\Support\Format::money($headerBalances['available']) }}</p></div>
                                </div>
                            </div>
                        @endif
                    </div>
                </x-card>
            @endif

            {{-- ---------------------- ÉTAPE 3 — LIGNES DE BESOIN ---------------------- --}}
            @if ($step === 3)
                <x-card title="Étape 3 — Lignes de besoin" accent>
                    <div class="mb-3 flex items-center justify-between">
                        <p class="text-sm text-muted">Détaillez chaque poste. Le montant est calculé automatiquement (quantité × coût unitaire).</p>
                        <x-button size="sm" variant="secondary" icon="plus" wire:click="addLine">Ajouter une ligne</x-button>
                    </div>

                    <div class="space-y-3">
                        @foreach ($lines as $i => $line)
                            <div wire:key="line-{{ $i }}" class="rounded-lg border border-border p-3">
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                                    <div class="sm:col-span-12">
                                        <label class="sr-only" for="ln-desc-{{ $i }}">Désignation de la ligne {{ $i + 1 }}</label>
                                        <input id="ln-desc-{{ $i }}" wire:model.blur="lines.{{ $i }}.description" placeholder="Désignation / description *" class="gb-input" />
                                        @error("lines.$i.description") <p class="mt-1 text-xs text-danger-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="sm:col-span-3">
                                        <label class="sr-only" for="ln-type-{{ $i }}">Nature économique</label>
                                        <select id="ln-type-{{ $i }}" wire:model="lines.{{ $i }}.item_type" class="gb-input" aria-label="Nature économique">
                                            @foreach ($typeLabels as $val => $lbl)<option value="{{ $val }}">{{ $lbl }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="sr-only" for="ln-unit-{{ $i }}">Unité</label>
                                        <input id="ln-unit-{{ $i }}" wire:model.blur="lines.{{ $i }}.unit_of_measure" placeholder="Unité" class="gb-input" />
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="sr-only" for="ln-qty-{{ $i }}">Quantité</label>
                                        <input id="ln-qty-{{ $i }}" type="number" step="0.01" min="0" wire:model.live.debounce.400ms="lines.{{ $i }}.quantity" placeholder="Qté *" class="gb-input text-right" />
                                        @error("lines.$i.quantity") <p class="mt-1 text-xs text-danger-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="sr-only" for="ln-pu-{{ $i }}">Coût unitaire</label>
                                        <input id="ln-pu-{{ $i }}" type="number" step="0.01" min="0" wire:model.live.debounce.400ms="lines.{{ $i }}.unit_price" placeholder="Coût unit. *" class="gb-input text-right" />
                                        @error("lines.$i.unit_price") <p class="mt-1 text-xs text-danger-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="flex items-center justify-end sm:col-span-3">
                                        <span class="text-xs text-muted-soft">Montant&nbsp;</span>
                                        <span class="num font-semibold text-ink">{{ \App\Support\Format::money($lineAmounts[$i] ?? 0) }}</span>
                                    </div>
                                    <div class="sm:col-span-6">
                                        <label class="sr-only" for="ln-bl-{{ $i }}">Imputation de la ligne</label>
                                        <select id="ln-bl-{{ $i }}" wire:model.live="lines.{{ $i }}.budget_line_id" class="gb-input" aria-label="Imputation budgétaire de la ligne">
                                            <option value="">Imputation : héritée de l'en-tête</option>
                                            @foreach ($budgetLines as $bl)<option value="{{ $bl->id }}">{{ $bl->code }} — {{ $bl->label }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div class="sm:col-span-6">
                                        <label class="sr-only" for="ln-obs-{{ $i }}">Observations</label>
                                        <input id="ln-obs-{{ $i }}" wire:model.blur="lines.{{ $i }}.specifications" placeholder="Observations éventuelles" class="gb-input" />
                                    </div>
                                </div>
                                <div class="mt-2 flex justify-end">
                                    <button type="button" wire:click="removeLine({{ $i }})" class="focus-ring rounded text-xs font-medium text-danger-600 hover:underline">Supprimer la ligne</button>
                                </div>
                            </div>
                        @endforeach
                        @error('lines') <p class="text-xs text-danger-600">{{ $message }}</p> @enderror
                    </div>

                    {{-- Totaux & TVA indicative --}}
                    <div class="mt-4 rounded-lg border border-border bg-canvas-subtle p-4">
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div><p class="text-xs text-muted-soft">Sous-total (HT)</p><p class="mt-1 num text-lg font-bold text-ink">@montant($subtotal)</p></div>
                            <div>
                                <x-form.field label="TVA indicative (%)" name="vat_rate" help="Affichage seul — le montant imputé reste HT.">
                                    <input type="number" step="0.1" min="0" max="100" wire:model.live.debounce.400ms="vat_rate" class="gb-input text-right" />
                                </x-form.field>
                            </div>
                            <div><p class="text-xs text-muted-soft">Total TTC indicatif</p><p class="mt-1 num text-lg font-bold text-ink">@montant($ttc)</p>
                                <p class="text-xs text-muted-soft">dont TVA {{ \App\Support\Format::money($vat) }}</p></div>
                        </div>
                    </div>

                    {{-- Contrôle budgétaire par imputation --}}
                    @if ($byBudgetLine->isNotEmpty())
                        <div class="mt-4">
                            <h3 class="mb-2 text-[13px] font-semibold uppercase tracking-wide text-primary-900">Contrôle budgétaire par imputation</h3>
                            <div class="overflow-x-auto">
                                <table class="gb-table">
                                    <thead><tr><th>Ligne budgétaire</th><th class="num">Demandé</th><th class="num">Disponible</th><th class="num">Solde prévisionnel</th><th>État</th></tr></thead>
                                    <tbody>
                                        @foreach ($byBudgetLine as $u)
                                            <tr>
                                                <td class="text-ink">{{ $u['code'] }} — <span class="text-muted">{{ $u['label'] }}</span></td>
                                                <td class="num">{{ \App\Support\Format::money($u['requested']) }}</td>
                                                <td class="num">{{ $u['available'] !== null ? \App\Support\Format::money($u['available']) : '—' }}</td>
                                                <td class="num {{ $u['overrun'] ? 'font-semibold text-danger-600' : 'text-ink' }}">{{ $u['projected'] !== null ? \App\Support\Format::money($u['projected']) : '—' }}</td>
                                                <td>
                                                    @if ($u['available'] === null)<x-badge variant="neutral">Imputation à définir</x-badge>
                                                    @elseif ($u['overrun'])<x-badge variant="danger">Dépassement</x-badge>
                                                    @else<x-badge variant="success">Couvert</x-badge>@endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </x-card>
            @endif

            {{-- ---------------------- ÉTAPE 4 — OBSERVATIONS, PIÈCES & SOUMISSION ---------------------- --}}
            @if ($step === 4)
                <x-card title="Étape 4 — Observations & prévisualisation" accent>
                    <x-form.section title="Observations générales" :cols="1">
                        <x-form.textarea label="Observations" name="observations" rows="3" wire:model.blur="observations"
                            help="Remarques complémentaires à l'attention des valideurs (facultatif)." />
                    </x-form.section>

                    {{-- Prévisualisation synthétique --}}
                    <div class="mt-5">
                        <h3 class="mb-2 text-[13px] font-semibold uppercase tracking-wide text-primary-900">Prévisualisation du dossier</h3>
                        <dl class="grid gap-x-6 gap-y-3 rounded-lg border border-border p-4 sm:grid-cols-2">
                            <div><dt class="text-xs text-muted-soft">Objet</dt><dd class="text-sm font-medium text-ink">{{ $subject ?: '—' }}</dd></div>
                            <div><dt class="text-xs text-muted-soft">Type / priorité</dt><dd class="text-sm text-ink">{{ $typeLabels[$need_type] ?? $need_type }} · {{ $priorityLabels[$priority] ?? $priority }}</dd></div>
                            <div><dt class="text-xs text-muted-soft">Imputation d'en-tête</dt><dd class="text-sm text-ink">{{ $headerLine?->code ?? '—' }}</dd></div>
                            <div><dt class="text-xs text-muted-soft">Rattachement</dt><dd class="text-sm text-ink">{{ ['aligned' => 'PAP', 'off_pap' => 'Hors-PAP', 'mixed' => 'Mixte', 'unknown' => '—'][$papStatus] }}</dd></div>
                            <div class="sm:col-span-2"><dt class="text-xs text-muted-soft">Montant total estimé (HT)</dt><dd class="num text-base font-bold text-ink">@montant($subtotal)</dd></div>
                        </dl>
                    </div>

                    {{-- Pièces justificatives (GED) — nécessite un dossier enregistré --}}
                    <div class="mt-5">
                        <h3 class="mb-2 text-[13px] font-semibold uppercase tracking-wide text-primary-900">Pièces justificatives</h3>
                        @if ($editingId)
                            @livewire('shared.document-attachments', ['entityType' => 'Need', 'entityId' => $editingId], key('docs-'.$editingId))
                        @else
                            <x-info-box icon="document" title="Enregistrez d'abord un brouillon">
                                Les pièces justificatives peuvent être jointes une fois le dossier enregistré en brouillon.
                            </x-info-box>
                        @endif
                    </div>

                    <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-border pt-4">
                        <x-button variant="success" icon="check-circle" wire:click="submitForValidation"
                            wire:confirm="Soumettre définitivement ce besoin pour validation ?">Soumettre pour validation</x-button>
                        <x-button variant="secondary" icon="document" wire:click="saveDraft">Enregistrer le brouillon</x-button>
                        <x-button variant="ghost" icon="arrow-left" :href="route('depense.besoins')" wire:navigate>Annuler</x-button>
                    </div>
                </x-card>
            @endif

            {{-- Navigation entre étapes --}}
            <div class="flex flex-wrap items-center justify-between gap-2">
                @if ($step > 1)
                    <x-button variant="secondary" icon="chevron-left" wire:click="prevStep">Précédent</x-button>
                @else<span></span>@endif
                @if ($step < 4)
                    <div class="flex items-center gap-2">
                        <x-button variant="ghost" icon="document" wire:click="saveAndContinue">Enregistrer et continuer</x-button>
                        <x-button variant="primary" icon-trailing="chevron-right" wire:click="nextStep">Suivant</x-button>
                    </div>
                @endif
            </div>
        </div>

        {{-- ============================ PANNEAU RÉCAPITULATIF PERMANENT ============================ --}}
        <div class="space-y-4">
            <div class="lg:sticky lg:top-4">
                <x-card title="Récapitulatif du dossier" accent>
                    {{-- Complétude --}}
                    <div class="mb-4">
                        <div class="mb-1 flex items-center justify-between text-xs">
                            <span class="font-medium text-muted">Complétude du dossier</span>
                            <span class="font-semibold text-ink">{{ $completeness }} %</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-canvas-subtle">
                            <div class="h-full rounded-full {{ $completeness >= 100 ? 'bg-success-500' : 'bg-primary-600' }}" style="width: {{ $completeness }}%"></div>
                        </div>
                    </div>

                    <dl class="space-y-2.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-muted-soft">Numéro</dt>
                            <dd class="text-right font-medium text-ink">{{ $reference ?? 'À attribuer' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted-soft">Statut</dt>
                            <dd class="text-right"><x-badge-statut :status="$currentStatus ?? 'draft'" /></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted-soft">Demandeur</dt>
                            <dd class="text-right text-ink">{{ auth()->user()?->display_name }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted-soft">Structure</dt>
                            <dd class="max-w-[60%] truncate text-right text-ink">{{ $orgUnits->firstWhere('id', $organization_unit_id)?->short_label ?? $orgUnits->firstWhere('id', $organization_unit_id)?->label ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted-soft">Priorité</dt>
                            <dd class="text-right"><x-badge-type :type="$priority" /></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted-soft">Imputation</dt>
                            <dd class="text-right text-ink">{{ $headerLine?->code ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted-soft">Rattachement</dt>
                            <dd class="text-right">
                                @if ($papStatus === 'aligned')<x-badge variant="violet">PAP</x-badge>
                                @elseif ($papStatus === 'off_pap')<x-badge variant="info">Hors-PAP</x-badge>
                                @elseif ($papStatus === 'mixed')<x-badge variant="amber">Mixte</x-badge>
                                @else<span class="text-muted-soft">—</span>@endif
                            </dd></div>
                    </dl>

                    <div class="mt-4 rounded-lg bg-primary-900 px-4 py-3 text-white">
                        <p class="text-xs text-white/70">Montant total estimé (HT)</p>
                        <p class="num mt-0.5 text-xl font-bold">@montant($subtotal)</p>
                    </div>

                    @if ($headerBalances)
                        <div class="mt-3 rounded-lg border p-3 {{ $subtotal > $headerBalances['available'] ? 'border-danger-200 bg-danger-50/50' : 'border-success-200 bg-success-50/40' }}">
                            <div class="flex justify-between text-sm"><span class="text-muted-soft">Disponible</span><span class="num text-ink">{{ \App\Support\Format::money($headerBalances['available']) }}</span></div>
                            <div class="flex justify-between text-sm"><span class="text-muted-soft">Solde prévisionnel</span>
                                <span class="num font-semibold {{ $subtotal > $headerBalances['available'] ? 'text-danger-600' : 'text-success-700' }}">{{ \App\Support\Format::money($headerBalances['available'] - $subtotal) }}</span></div>
                            @if ($subtotal > $headerBalances['available'])
                                <p class="mt-1 flex items-center gap-1 text-xs text-danger-600"><x-icon name="x-circle" class="h-3.5 w-3.5" />Le montant demandé dépasse les crédits disponibles.</p>
                            @endif
                        </div>
                    @endif

                    <p class="mt-4 text-xs text-muted-soft">
                        Les champs marqués <span class="text-danger-600">*</span> sont obligatoires. La séparation des fonctions s'applique :
                        le demandeur ne valide pas son propre besoin.
                    </p>
                </x-card>

                @if ($editingId)
                    <x-card title="Pièces justificatives" accent class="mt-4">
                        @livewire('shared.document-attachments', ['entityType' => 'Need', 'entityId' => $editingId], key('docs-sidebar-'.$editingId))
                    </x-card>
                @else
                    <x-info-box icon="document" title="Pièces justificatives" class="mt-4">
                        Enregistrez d'abord un brouillon pour joindre des pièces. Elles resteront accessibles après reconnexion.
                    </x-info-box>
                @endif
            </div>
        </div>
    </div>
</div>
