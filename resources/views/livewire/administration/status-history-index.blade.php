<div>
    <x-page-header
        title="Historique des statuts"
        description="Traçabilité des transitions de statuts métier"
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Historique des statuts']]"
    />

    <x-card :padding="false">
        <x-toolbar>
            <x-slot:filters>
                <x-form.select wire:model.live="entityFilter" aria-label="Filtrer par entité">
                    <option value="">Entité : Toutes</option>
                    <option value="Need">Besoin</option>
                    <option value="Commitment">Engagement</option>
                    <option value="Liquidation">Liquidation</option>
                    <option value="PaymentOrder">Ordonnancement</option>
                    <option value="Payment">Paiement</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="$set('entityFilter','')">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Date &amp; heure</th>
                        <th>Entité</th>
                        <th>Transition</th>
                        <th>Par</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($histories as $h)
                        <tr wire:key="status-{{ $h->id }}">
                            <td class="whitespace-nowrap text-muted">@dateHeureFr($h->changed_at)</td>
                            <td class="font-mono text-xs text-ink">{{ $h->entity_type }} <span class="text-muted-soft">·</span> <span class="text-muted">{{ Str::limit($h->entity_id, 8) }}</span></td>
                            <td>
                                <div class="flex items-center gap-1.5">
                                    <x-badge-statut :status="$h->old_status ?? 'draft'" />
                                    <x-icon name="arrow-right" class="h-4 w-4 text-muted-soft" />
                                    <x-badge-statut :status="$h->new_status" />
                                </div>
                            </td>
                            <td class="text-ink">{{ $h->changedByUser?->display_name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="p-0!">
                                <x-empty-state icon="refresh" title="Aucun historique"
                                    description="Aucune transition de statut ne correspond à votre filtre." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$histories" label="transitions" />
        </x-slot:footer>
    </x-card>
</div>
