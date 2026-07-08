<div>
    <x-page-header
        title="Lots de paiement"
        description="Regroupement, signature/co-signature bancaire et transmission des paiements validés."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Lots de paiement'],
        ]"
    />

    @if (session('success'))
        <x-alert variant="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif
    @if (session('error'))
        <x-alert variant="danger" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Constitution d'un lot à partir des paiements validés. --}}
        <x-card title="Paiements validés à regrouper" accent :padding="false">
            @if ($validatedPayments->isEmpty())
                <x-empty-state class="p-6" title="Aucun paiement validé en attente de lot." />
            @else
                <div class="max-h-96 overflow-y-auto">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-surface text-left text-xs uppercase text-muted">
                            <tr>
                                <th class="w-8 px-3 py-2"></th>
                                <th class="px-3 py-2">Référence</th>
                                <th class="px-3 py-2">Bénéficiaire</th>
                                <th class="px-3 py-2 text-right">Montant</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($validatedPayments as $payment)
                                <tr>
                                    <td class="px-3 py-2"><input type="checkbox" value="{{ $payment->id }}" wire:model="selected" class="rounded border-border" /></td>
                                    <td class="px-3 py-2 font-medium">{{ $payment->reference }}</td>
                                    <td class="px-3 py-2 text-muted">{{ $payment->paymentOrder?->liquidation?->commitment?->thirdParty?->legal_name ?? '—' }}</td>
                                    <td class="px-3 py-2 text-right">{{ \App\Support\Format::money($payment->amount) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-end justify-end gap-2 border-t border-border p-3">
                    <x-form.select label="Compte payeur" name="payer_account_id" wire:model="payer_account_id" class="min-w-56">
                        <option value="">— Sélectionner —</option>
                        @foreach ($payerAccounts as $account)
                            <option value="{{ $account->id }}">{{ $account->label }} ({{ $account->reference }})</option>
                        @endforeach
                    </x-form.select>
                    <x-button icon="folder" wire:click="createBatch" wire:confirm="Constituer un lot avec les paiements sélectionnés ?">Constituer un lot</x-button>
                </div>
            @endif
        </x-card>

        {{-- File des lots : signature → transmission → confirmation. --}}
        <x-card title="Lots" accent :padding="false">
            @if ($batches->isEmpty())
                <x-empty-state class="p-6" title="Aucun lot." />
            @else
                <div class="divide-y divide-border">
                    @foreach ($batches as $batch)
                        <div class="p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="font-semibold">{{ $batch->reference }}</span>
                                    <span class="ml-2"><x-badge-statut :status="$batch->status" /></span>
                                    <span class="ml-2 text-sm text-muted">{{ $batch->items_count }} paiement(s) · {{ \App\Support\Format::money($batch->total_amount) }} FCFA · {{ $batch->payerAccount?->label }}</span>
                                    @if ($batch->requires_cosign)
                                        <span class="ml-1 text-xs text-warning-600">· co-signature ({{ $batch->signatures->count() }}/2)</span>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-button size="sm" variant="secondary" icon="printer" :href="route('depense.paiements.lots.pdf', $batch->id)" target="_blank">Imprimer</x-button>
                                    @can('payments.create')
                                        @if (in_array($batch->status, ['draft', 'in_signature']))
                                            <x-button size="sm" icon="pencil" wire:click="sign('{{ $batch->id }}')" wire:confirm="Signer ce lot ?">Signer</x-button>
                                        @elseif ($batch->status === 'signed')
                                            <x-button size="sm" variant="primary" icon="paper-airplane" wire:click="transmit('{{ $batch->id }}')" wire:confirm="Transmettre ce lot à la banque ?">Transmettre</x-button>
                                        @elseif ($batch->status === 'transmitted')
                                            <x-button size="sm" variant="success" icon="check-circle" wire:click="confirm('{{ $batch->id }}')" wire:confirm="Confirmer l'exécution bancaire du lot ?">Confirmer l'exécution</x-button>
                                        @endif
                                    @endcan
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>
    </div>
</div>
