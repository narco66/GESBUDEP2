<div>
    <x-page-header
        title="Journal d'audit"
        description="Piste d'audit des opérations sensibles — exercice {{ $exercise?->fiscal_year ?? '—' }}"
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Audit']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="download" :href="route('administration.audit.export')">Exporter CSV</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (entité, identifiant, action)…" />
            <x-slot:filters>
                <x-form.select wire:model.live="actionFilter" aria-label="Filtrer par action">
                    <option value="">Action : Toutes</option>
                    <option value="created">Création</option>
                    <option value="updated">Modification</option>
                    <option value="deleted">Suppression</option>
                </x-form.select>
                <x-form.select wire:model.live="entityFilter" aria-label="Filtrer par entité">
                    <option value="">Entité : Toutes</option>
                    <option value="Need">Besoin</option>
                    <option value="Commitment">Engagement</option>
                    <option value="User">Utilisateur</option>
                    <option value="BudgetMovement">Mouvement budgétaire</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="$set('search',''); $set('actionFilter',''); $set('entityFilter','')">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Date &amp; heure</th>
                        <th>Utilisateur</th>
                        <th>Action</th>
                        <th>Entité</th>
                        <th>Adresse IP</th>
                        <th>Empreinte</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr wire:key="audit-{{ $log->id }}">
                            <td class="whitespace-nowrap text-muted">@dateHeureFr($log->occurred_at)</td>
                            <td class="text-ink">{{ $log->user?->display_name ?? 'Système' }}</td>
                            <td><x-badge-statut :status="$log->action" /></td>
                            <td class="font-mono text-xs text-ink">{{ $log->entity_type }} <span class="text-muted-soft">·</span> <span class="text-muted">{{ Str::limit($log->entity_id, 8) }}</span></td>
                            <td class="font-mono text-xs text-muted">{{ $log->ip ?? '—' }}</td>
                            <td class="font-mono text-[10px] text-muted-soft">{{ Str::limit($log->hash_chain, 16) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-0!">
                                <x-empty-state icon="clock" title="Aucune entrée d'audit"
                                    description="Aucune opération ne correspond à vos filtres pour cet exercice." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$logs" label="entrées" />
        </x-slot:footer>
    </x-card>
</div>
