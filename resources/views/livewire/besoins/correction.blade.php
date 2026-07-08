<div>
    <x-page-header
        :title="'Correction — ' . $need->reference"
        :description="$need->subject"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Expressions de besoins', 'url' => route('depense.besoins')],
            ['label' => $need->reference, 'url' => route('depense.besoins.show', $need)],
            ['label' => 'Correction'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow-left" :href="route('depense.besoins.show', $need)">Retour</x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4"><x-info-box icon="check-circle" title="Correction">{{ session('success') }}</x-info-box></div>
    @endif

    {{-- Motif du retour + délai + priorité --}}
    <x-card title="Motif du retour" accent class="mb-4">
        <p class="text-sm text-ink-soft whitespace-pre-line">{{ $return?->reason ?? 'Aucun motif enregistré.' }}</p>
        <div class="mt-3 flex flex-wrap gap-4 text-xs text-muted">
            @if ($return?->correction_due_date)
                <span><x-icon name="clock" class="mr-1 inline h-4 w-4" />Échéance : {{ $return->correction_due_date->format('d/m/Y') }}</span>
            @endif
            @if ($return?->correction_priority)
                <span>Priorité : <x-badge-statut :status="$return->correction_priority" /></span>
            @endif
            <span>Champs à corriger :
                @forelse ($unlocked as $f)
                    <span class="ml-1 inline-block rounded bg-warning-50 px-2 py-0.5 text-warning-700">{{ $correctableFields[$f] ?? $f }}</span>
                @empty
                    <span class="text-muted-soft">tous</span>
                @endforelse
            </span>
        </div>
    </x-card>

    <x-card title="Champs à corriger" accent>
        <div class="space-y-4">
            {{-- OBJET --}}
            <div>
                <p class="text-[13px] font-medium text-muted">Objet</p>
                @if (in_array('subject', $unlocked, true) || $unlocked === [])
                    <x-form.input name="subject" wire:model="subject" />
                @else
                    <p class="rounded-lg bg-canvas-subtle px-3 py-2 text-sm text-muted">{{ $subject ?: '—' }}</p>
                @endif
            </div>

            {{-- JUSTIFICATION --}}
            <div>
                <p class="text-[13px] font-medium text-muted">Justification</p>
                @if (in_array('justification', $unlocked, true) || $unlocked === [])
                    <x-form.textarea name="justification" rows="3" wire:model="justification" />
                @else
                    <p class="whitespace-pre-line rounded-lg bg-canvas-subtle px-3 py-2 text-sm text-muted">{{ $justification ?: '—' }}</p>
                @endif
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                {{-- BÉNÉFICIAIRE --}}
                <div>
                    <p class="text-[13px] font-medium text-muted">Bénéficiaire</p>
                    @if (in_array('beneficiary', $unlocked, true) || $unlocked === [])
                        <x-form.input name="beneficiary" wire:model="beneficiary" />
                    @else
                        <p class="rounded-lg bg-canvas-subtle px-3 py-2 text-sm text-muted">{{ $beneficiary ?: '—' }}</p>
                    @endif
                </div>
                {{-- DATE SOUHAITÉE --}}
                <div>
                    <p class="text-[13px] font-medium text-muted">Date souhaitée</p>
                    @if (in_array('desired_date', $unlocked, true) || $unlocked === [])
                        <x-form.input type="date" name="desired_date" wire:model="desired_date" />
                    @else
                        <p class="rounded-lg bg-canvas-subtle px-3 py-2 text-sm text-muted">{{ $desired_date ?: '—' }}</p>
                    @endif
                </div>
            </div>

            {{-- IMPUTATION --}}
            @if (in_array('budget_line_id', $unlocked, true) || $unlocked === [])
                <div>
                    <p class="text-[13px] font-medium text-muted">Imputation budgétaire</p>
                    <x-form.select name="budget_line_id" wire:model="budget_line_id">
                        <option value="">— Imputation —</option>
                        @foreach ($budgetLines as $bl)
                            <option value="{{ $bl->id }}">{{ $bl->code }} — {{ \Illuminate\Support\Str::limit($bl->label, 50) }}</option>
                        @endforeach
                    </x-form.select>
                </div>
            @endif

            {{-- OBSERVATIONS --}}
            <div>
                <p class="text-[13px] font-medium text-muted">Observations</p>
                @if (in_array('observations', $unlocked, true) || $unlocked === [])
                    <x-form.textarea name="observations" rows="2" wire:model="observations" />
                @else
                    <p class="whitespace-pre-line rounded-lg bg-canvas-subtle px-3 py-2 text-sm text-muted">{{ $observations ?: '—' }}</p>
                @endif
            </div>

            {{-- LIGNES --}}
            @if (in_array('lines', $unlocked, true) || $unlocked === [])
                <div>
                    <p class="mb-1 text-[13px] font-medium text-muted">Lignes (quantités / prix)</p>
                    <div class="overflow-x-auto">
                        <table class="gb-table">
                            <thead><tr><th>Désignation</th><th class="num">Quantité</th><th class="num">Coût unitaire</th></tr></thead>
                            <tbody>
                                @foreach ($lines as $i => $line)
                                    <tr wire:key="cl-{{ $i }}">
                                        <td><x-form.input name="lines.{{ $i }}.description" wire:model="lines.{{ $i }}.description" /></td>
                                        <td class="num"><x-form.input type="number" step="0.01" name="lines.{{ $i }}.quantity" wire:model="lines.{{ $i }}.quantity" /></td>
                                        <td class="num"><x-form.input type="number" step="0.01" name="lines.{{ $i }}.unit_price" wire:model="lines.{{ $i }}.unit_price" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <x-slot:footer>
            <div class="flex items-center justify-end gap-2">
                <x-button variant="secondary" icon="save" wire:click="save">Enregistrer</x-button>
                <x-button variant="primary" icon="paper-airplane" wire:click="resubmit">Corriger & resoumettre</x-button>
            </div>
        </x-slot:footer>
    </x-card>
</div>
