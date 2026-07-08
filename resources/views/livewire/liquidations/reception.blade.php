<div>
    <x-page-header
        title="Réception — {{ $liquidation->reference }}"
        description="Engagement {{ $liquidation->commitment?->reference }} — {{ $liquidation->commitment?->thirdParty?->legal_name }}"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Liquidations', 'url' => route('depense.liquidations')],
            ['label' => $liquidation->reference, 'url' => route('depense.liquidations.show', $liquidation)],
            ['label' => 'Réception'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow-left" :href="route('depense.liquidations.show', $liquidation)">Retour à la fiche</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <x-card title="Lignes réceptionnées" accent :padding="false">
                <div class="overflow-x-auto">
                    <table class="gb-table">
                        <thead>
                            <tr>
                                <th>Désignation</th>
                                <th class="num">Commandé</th>
                                <th class="num">Reçu</th>
                                <th class="num">Accepté</th>
                                <th class="num">Prix unitaire</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lines as $i => $line)
                                <tr wire:key="recline-{{ $i }}">
                                    <td class="text-ink">{{ $line['description'] }}</td>
                                    <td class="num"><input type="number" step="0.01" min="0" wire:model="lines.{{ $i }}.ordered_qty" class="gb-input w-24 text-right" /></td>
                                    <td class="num"><input type="number" step="0.01" min="0" wire:model="lines.{{ $i }}.received_qty" class="gb-input w-24 text-right" /></td>
                                    <td class="num"><input type="number" step="0.01" min="0" wire:model="lines.{{ $i }}.accepted_qty" class="gb-input w-24 text-right" /></td>
                                    <td class="num"><input type="number" step="0.01" min="0" wire:model="lines.{{ $i }}.unit_price" class="gb-input w-32 text-right" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="border-t border-border px-5 py-3 text-xs text-muted">Contrôles serveur : reçu ≤ commandé, accepté ≤ reçu. Une réception rejetée bloque la liquidation.</p>
            </x-card>
        </div>

        <div class="space-y-4">
            <x-card title="Procès-verbal">
                <div class="space-y-3">
                    <x-form.select label="Type de réception" name="reception_type" wire:model="reception_type">
                        <option value="provisional">Provisoire</option>
                        <option value="final">Définitive</option>
                        <option value="partial">Partielle</option>
                    </x-form.select>
                    <x-form.input type="date" label="Date de réception" name="reception_date" wire:model="reception_date" />
                    <x-form.input label="Lieu de réception" name="location" wire:model="location" />
                    <x-form.select label="Décision (PV)" name="decision" wire:model.live="decision">
                        <option value="provisional">Réception provisoire</option>
                        <option value="final">Réception définitive</option>
                        <option value="reserves">Réception avec réserves</option>
                        <option value="rejected">Rejet de livraison</option>
                    </x-form.select>
                    @if (in_array($decision, ['reserves', 'rejected']))
                        <x-form.textarea label="Réserves / motif" name="reserves" rows="3" wire:model="reserves" />
                    @endif
                    <x-button variant="primary" icon="check" wire:click="save" class="w-full">Enregistrer la réception</x-button>
                </div>
            </x-card>
        </div>
    </div>
</div>
