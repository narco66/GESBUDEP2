@php
    $typeVariants = [
        'virement' => 'primary',
        'transfert' => 'info',
        'rectification' => 'warning',
    ];
    $typeLabels = [
        'virement' => 'Virement',
        'transfert' => 'Transfert',
        'rectification' => 'Rectification',
    ];
@endphp

<div>
    <x-page-header
        title="Mouvements budgétaires"
        description="Virements, transferts et rectifications entre lignes budgétaires."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Budget'],
            ['label' => 'Mouvements'],
        ]"
    >
        <x-slot:actions>
            @can('budget.manage')
                <x-button variant="navy" icon="plus" wire:click="openCreate">Nouveau mouvement</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box>
        </div>
    @endif

    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Référence</th>
                        <th>Type de mouvement</th>
                        <th>Ligne source</th>
                        <th>Ligne cible</th>
                        <th class="num">Montant</th>
                        <th>Date d'effet</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($movements as $movement)
                        <tr wire:key="movement-{{ $movement->id }}">
                            <td class="font-mono text-xs text-ink">{{ $movement->reference }}</td>
                            <td>
                                <x-badge :variant="$typeVariants[$movement->movement_type] ?? 'neutral'">
                                    {{ $typeLabels[$movement->movement_type] ?? \Illuminate\Support\Str::of($movement->movement_type)->headline() }}
                                </x-badge>
                            </td>
                            <td class="text-muted">{{ $movement->sourceLine?->code ?? '—' }}</td>
                            <td class="text-muted">{{ $movement->targetLine?->code ?? '—' }}</td>
                            <td class="num">@montant($movement->amount)</td>
                            <td class="text-muted">{{ $movement->effective_date ? \App\Support\Format::dateFr($movement->effective_date) : '—' }}</td>
                            <td><x-badge-statut :status="$movement->status" /></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-0!">
                                <x-empty-state icon="document" title="Aucun mouvement budgétaire"
                                    description="Aucun virement, transfert ou rectification n'a encore été enregistré pour cet exercice.">
                                    @can('budget.manage')
                                        <x-button variant="navy" icon="plus" wire:click="openCreate">Nouveau mouvement</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($movements instanceof \Illuminate\Contracts\Pagination\Paginator)
            <x-slot:footer>
                <x-pagination :paginator="$movements" label="mouvements" />
            </x-slot:footer>
        @endif
    </x-card>

    <x-modal :feedback="$modalFeedback ?? null" :show="$showModal" title="Nouveau mouvement budgétaire" size="lg">
        <div class="space-y-4">
            <x-form.select label="Type de mouvement" name="movement_type" required wire:model="movement_type">
                <option value="virement">Virement</option>
                <option value="transfert">Transfert</option>
                <option value="rectification">Rectification</option>
            </x-form.select>

            <x-form.select label="Ligne source" name="source_line_id" required wire:model="source_line_id" placeholder="— Sélectionner —">
                @foreach ($budgetLines as $line)
                    <option value="{{ $line->id }}">{{ $line->code }} — {{ $line->label }}</option>
                @endforeach
            </x-form.select>

            <x-form.select label="Ligne cible" name="target_line_id" required wire:model="target_line_id" placeholder="— Sélectionner —">
                @foreach ($budgetLines as $line)
                    <option value="{{ $line->id }}">{{ $line->code }} — {{ $line->label }}</option>
                @endforeach
            </x-form.select>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.montant label="Montant" name="amount" required wire:model="amount" />
                <x-form.date label="Date d'effet" name="effective_date" required wire:model="effective_date" />
            </div>

            <x-form.textarea label="Motif" name="reason" rows="2" :maxlength="500" wire:model="reason" />
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button variant="navy" icon="check" wire:click="save">Valider le mouvement</x-button>
        </x-slot:footer>
    </x-modal>
</div>
