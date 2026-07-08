<div>
    <x-page-header
        title="Journal d'intégrations"
        description="Traçabilité des échanges avec les systèmes externes (banque, ERP, webhooks)"
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Intégrations']]"
    >
        @can('integrations.manage')
            <x-slot:actions>
                <x-button variant="secondary" icon="bank" :href="route('administration.integrations.bank')">Connecteur banque</x-button>
                <x-button variant="secondary" icon="database" :href="route('administration.integrations.erp')">Connecteur ERP</x-button>
                <x-button variant="navy" icon="upload" :href="route('administration.integrations.import')">Import relevé bancaire</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>

    <x-card :padding="false">
        <x-toolbar>
            <x-slot:filters>
                <x-form.select wire:model.live="providerFilter" aria-label="Filtrer par fournisseur">
                    <option value="">Fournisseur : Tous</option>
                    <option value="bank">Banque</option>
                    <option value="webhook">Webhook</option>
                    <option value="erp">ERP</option>
                </x-form.select>
                <x-form.select wire:model.live="statusFilter" aria-label="Filtrer par statut">
                    <option value="">Statut : Tous</option>
                    <option value="pending">En attente</option>
                    <option value="success">Succès</option>
                    <option value="failed">Échec</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="$set('providerFilter',''); $set('statusFilter','')">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Date &amp; heure</th>
                        <th>Fournisseur</th>
                        <th>Événement</th>
                        <th>Référence</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        @php
                            $intVariant = ['pending' => 'warning', 'success' => 'success', 'failed' => 'danger'][$log->status] ?? 'neutral';
                            $intLabel = ['pending' => 'En attente', 'success' => 'Succès', 'failed' => 'Échec'][$log->status] ?? $log->status;
                        @endphp
                        <tr wire:key="integration-{{ $log->id }}">
                            <td class="whitespace-nowrap text-muted">@dateHeureFr($log->created_at)</td>
                            <td class="text-ink">{{ $log->provider }} <span class="text-xs text-muted-soft">({{ $log->direction }})</span></td>
                            <td class="text-ink">{{ $log->event_type }}</td>
                            <td class="font-mono text-xs text-muted">{{ $log->reference ?? '—' }}</td>
                            <td><x-badge :variant="$intVariant" dot>{{ $intLabel }}</x-badge></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-0!">
                                <x-empty-state icon="flow" title="Aucune intégration enregistrée"
                                    description="Aucun échange ne correspond à vos filtres." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$logs" label="échanges" />
        </x-slot:footer>
    </x-card>
</div>
