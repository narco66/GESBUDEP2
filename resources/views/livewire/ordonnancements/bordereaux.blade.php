<div>
    <x-page-header
        title="Bordereaux comptables"
        description="Transmission des mandats à l'Agent comptable et prise en charge comptable (ordonnateur ≠ comptable)."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Bordereaux comptables'],
        ]"
    />

    @if (session('success'))
        <x-alert variant="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif
    @if (session('error'))
        <x-alert variant="danger" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Ordonnateur : constitution & transmission des bordereaux. --}}
        @if ($canOrder)
            <x-card title="Ordonnancements émis à transmettre" accent :padding="false">
                @if ($issuedOrders->isEmpty())
                    <x-empty-state class="p-6" title="Aucun ordonnancement émis en attente de transmission." />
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
                                @foreach ($issuedOrders as $order)
                                    <tr>
                                        <td class="px-3 py-2"><input type="checkbox" value="{{ $order->id }}" wire:model="selected" class="rounded border-border" /></td>
                                        <td class="px-3 py-2 font-medium">{{ $order->reference }}</td>
                                        <td class="px-3 py-2 text-muted">{{ $order->beneficiary_name ?? $order->liquidation?->commitment?->thirdParty?->legal_name ?? '—' }}</td>
                                        <td class="px-3 py-2 text-right">{{ \App\Support\Format::money($order->ordered_amount) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="flex justify-end border-t border-border p-3">
                        <x-button icon="folder" wire:click="createBatch" wire:confirm="Constituer un bordereau avec les ordonnancements sélectionnés ?">
                            Constituer un bordereau
                        </x-button>
                    </div>
                @endif
            </x-card>
        @endif

        {{-- Comptable : file des bordereaux transmis / à traiter. --}}
        <x-card title="Bordereaux" accent :padding="false" @class(['lg:col-span-2' => ! $canOrder])>
            @if ($batches->isEmpty())
                <x-empty-state class="p-6" title="Aucun bordereau." />
            @else
                <div class="divide-y divide-border">
                    @foreach ($batches as $batch)
                        <div class="p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="font-semibold">{{ $batch->reference }}</span>
                                    <span class="ml-2"><x-badge-statut :status="$batch->status" /></span>
                                    <span class="ml-2 text-sm text-muted">{{ $batch->items_count }} mandat(s) · {{ \App\Support\Format::money($batch->total_amount) }} FCFA</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-button size="sm" variant="secondary" icon="printer" :href="route('depense.bordereaux.pdf', $batch->id)" target="_blank">Imprimer</x-button>
                                    @if ($canOrder && $batch->status === 'draft')
                                        <x-button size="sm" icon="paper-airplane" wire:click="transmit('{{ $batch->id }}')" wire:confirm="Transmettre ce bordereau au comptable ?">Transmettre</x-button>
                                    @endif
                                    @if ($canAccount && $batch->status === 'transmitted')
                                        <x-button size="sm" variant="primary" icon="download" wire:click="acknowledge('{{ $batch->id }}')" wire:confirm="Accuser réception de ce bordereau ?">Accuser réception</x-button>
                                    @endif
                                </div>
                            </div>

                            {{-- Prise en charge ligne à ligne (comptable) sur bordereau réceptionné. --}}
                            @if ($canAccount && in_array($batch->status, ['acknowledged', 'partially_taken_charge']))
                                <div class="mt-3 overflow-hidden rounded-lg border border-border">
                                    <table class="w-full text-sm">
                                        <tbody class="divide-y divide-border">
                                            @foreach ($batch->items as $item)
                                                <tr>
                                                    <td class="px-3 py-2 font-medium">{{ $item->paymentOrder?->reference }}</td>
                                                    <td class="px-3 py-2 text-right">{{ \App\Support\Format::money($item->amount) }}</td>
                                                    <td class="px-3 py-2 text-right">
                                                        @if ($item->paymentOrder && $item->paymentOrder->status === 'received')
                                                            <x-button size="sm" variant="success" wire:click="takeCharge('{{ $item->paymentOrder->id }}')" wire:confirm="Prendre en charge cet ordonnancement ?">Prendre en charge</x-button>
                                                            <x-button size="sm" variant="danger-outline" wire:click="openReject('{{ $item->paymentOrder->id }}')">Rejeter</x-button>
                                                        @else
                                                            <x-badge-statut :status="$item->status" />
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>
    </div>

    <x-modal :feedback="$modalFeedback ?? null" :show="$showRejectModal" close="$set('showRejectModal', false)" title="Rejet comptable" size="md">
        <p class="mb-3 text-sm text-muted">Décision motivée de l'Agent comptable. L'ordonnancement repart au circuit.</p>
        <x-form.textarea label="Motif" name="rejectReason" rows="4" required wire:model="rejectReason" placeholder="Motif obligatoire (min. 3 caractères)" />
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showRejectModal', false)">Annuler</x-button>
            <x-button variant="danger" wire:click="confirmReject" icon="x-circle">Confirmer le rejet</x-button>
        </x-slot:footer>
    </x-modal>
</div>
