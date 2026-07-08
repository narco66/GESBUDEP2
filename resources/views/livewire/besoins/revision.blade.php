<div>
    <x-page-header
        :title="'Révision — ' . $need->reference"
        :description="$need->subject"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Expressions de besoins', 'url' => route('depense.besoins')],
            ['label' => $need->reference, 'url' => route('depense.besoins.show', $need)],
            ['label' => 'Révision'],
        ]"
    >
        <x-slot:actions>
            <span class="mr-2"><x-badge-statut :status="$need->status" /></span>
            <x-button variant="secondary" icon="arrow-left" :href="route('depense.besoins.show', $need)">Retour</x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4"><x-info-box icon="check-circle" title="Révision">{{ session('success') }}</x-info-box></div>
    @endif

    {{-- Analyse d'impact synthétique --}}
    <x-card title="Impact & procédure" accent class="mb-4">
        <div class="grid gap-3 sm:grid-cols-4 text-sm">
            <div><p class="text-xs text-muted-soft">Montant validé</p><p class="font-semibold">@money($analysis['reference_amount'])</p></div>
            <div><p class="text-xs text-muted-soft">Engagé</p><p class="font-semibold">@money($analysis['committed'])</p></div>
            <div><p class="text-xs text-muted-soft">Réductible</p><p class="font-semibold">@money($analysis['reducible'])</p></div>
            <div><p class="text-xs text-muted-soft">Payé</p><p class="font-semibold">@money($analysis['paid'])</p></div>
        </div>
        <p class="mt-3 rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-xs text-warning-800">{{ $analysis['procedure'] }}</p>
    </x-card>

    {{-- 1. DEMANDE DE RÉVISION (besoin validé, pas de demande en cours) --}}
    @if (in_array($need->status, ['approved', 'reserved', 'transformed', 'closed']) && ! $pending)
        @can('requestRevision', $need)
            <x-card title="Demander une révision" accent class="mb-4">
                <div class="space-y-4">
                    <x-form.textarea label="Motif de la révision" name="reason" rows="3" required wire:model="reason" />
                    <div>
                        <p class="mb-1.5 text-[13px] font-medium text-muted">Champs à réviser (aucun coché = tous)</p>
                        <div class="grid gap-1.5 sm:grid-cols-2">
                            @foreach ($correctableFields as $key => $label)
                                <label class="inline-flex items-center gap-2 text-sm">
                                    <input type="checkbox" value="{{ $key }}" wire:model="fields" class="rounded border-border" /> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
                <x-slot:footer>
                    <x-button variant="primary" icon="pencil" wire:click="requestRevision">Demander la révision</x-button>
                </x-slot:footer>
            </x-card>
        @endcan
    @endif

    {{-- 2. AUTORISATION (demande en attente) --}}
    @if ($pending)
        <x-card title="Demande de révision en attente" accent class="mb-4">
            <p class="text-sm text-ink-soft whitespace-pre-line">{{ $pending->reason }}</p>
            <p class="mt-2 text-xs text-muted">Demandée par {{ $pending->requestedBy?->display_name ?? '—' }} le {{ optional($pending->requested_at)->format('d/m/Y H:i') }}</p>
            @can('authorizeRevision', $need)
                <div class="mt-4 space-y-3">
                    <x-form.input label="Référence d'autorisation" name="authorizationReference" wire:model="authorizationReference" placeholder="N° de décision / note" />
                    <div class="flex items-center gap-2">
                        <x-button variant="success" icon="check" wire:click="authorizeRevision">Autoriser</x-button>
                    </div>
                    <div class="border-t border-border pt-3">
                        <x-form.input label="Motif de refus" name="refuseReason" wire:model="refuseReason" />
                        <div class="mt-2"><x-button variant="danger-outline" icon="x-circle" wire:click="refuseRevision">Refuser</x-button></div>
                    </div>
                </div>
            @endcan
        </x-card>
    @endif

    {{-- 3. APPLICATION (besoin en révision) --}}
    @if ($need->status === 'under_revision')
        @can('needs.request-revision')
            <x-card title="Appliquer la révision" accent class="mb-4">
                <div class="space-y-4">
                    @if ($unlocked === [] || in_array('subject', $unlocked, true))
                        <x-form.input label="Objet" name="subject" wire:model="subject" />
                    @endif
                    @if ($unlocked === [] || in_array('justification', $unlocked, true))
                        <x-form.textarea label="Justification" name="justification" rows="3" wire:model="justification" />
                    @endif
                    @if ($unlocked === [] || in_array('budget_line_id', $unlocked, true))
                        <x-form.select label="Imputation budgétaire" name="budget_line_id" wire:model="budget_line_id">
                            <option value="">— Imputation —</option>
                            @foreach ($budgetLines as $bl)
                                <option value="{{ $bl->id }}">{{ $bl->code }} — {{ \Illuminate\Support\Str::limit($bl->label, 50) }}</option>
                            @endforeach
                        </x-form.select>
                    @endif
                    @if ($unlocked === [] || in_array('lines', $unlocked, true))
                        <div>
                            <p class="mb-1 text-[13px] font-medium text-muted">Lignes</p>
                            <table class="gb-table">
                                <thead><tr><th>Désignation</th><th class="num">Quantité</th><th class="num">Coût unitaire</th></tr></thead>
                                <tbody>
                                    @foreach ($lines as $i => $line)
                                        <tr wire:key="rl-{{ $i }}">
                                            <td><x-form.input name="lines.{{ $i }}.description" wire:model="lines.{{ $i }}.description" /></td>
                                            <td class="num"><x-form.input type="number" step="0.01" name="lines.{{ $i }}.quantity" wire:model="lines.{{ $i }}.quantity" /></td>
                                            <td class="num"><x-form.input type="number" step="0.01" name="lines.{{ $i }}.unit_price" wire:model="lines.{{ $i }}.unit_price" /></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                <x-slot:footer>
                    <x-button variant="primary" icon="check" wire:click="applyRevision">Appliquer & resoumettre</x-button>
                </x-slot:footer>
            </x-card>
        @endcan
    @endif

    {{-- Historique des versions --}}
    <x-card title="Historique des versions" accent>
        @if ($versions->count() > 1)
            <x-slot:actions>
                <x-button size="sm" variant="secondary" icon="scale" :href="route('depense.besoins.compare', $need)">Comparer</x-button>
            </x-slot:actions>
        @endif
        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead><tr><th>Version</th><th>Statut figé</th><th class="num">Montant</th><th>Motif</th><th>Auteur</th><th>Date</th></tr></thead>
                <tbody>
                    @forelse ($versions as $v)
                        <tr wire:key="v-{{ $v->id }}">
                            <td class="font-mono text-xs">{{ $v->version_label }}</td>
                            <td><x-badge-statut :status="$v->snapshot_status" /></td>
                            <td class="num">@money($v->estimated_amount)</td>
                            <td class="text-muted">{{ \Illuminate\Support\Str::limit($v->reason, 40) ?: '—' }}</td>
                            <td class="text-muted">{{ $v->createdBy?->display_name ?? '—' }}</td>
                            <td class="text-muted">{{ $v->created_at?->format('d/m/Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-muted">Aucune version enregistrée.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</div>
