<div>
    <x-page-header
        title="Rapprochements de la chaîne"
        description="Écarts détectés entre les étapes : besoin, engagement, liquidation, ordonnancement, paiement."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Suivi, Rapprochement & Reporting'],
            ['label' => 'Rapprochements'],
        ]"
    >
        <x-slot:actions>
            @can('reconciliation.create')
                <x-button icon="refresh" wire:click="run" wire:loading.attr="disabled">Lancer le rapprochement</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4"><x-info-box icon="check-circle" title="Rapprochement">{{ session('success') }}</x-info-box></div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Écarts ouverts" :value="$openCount" :color="$openCount > 0 ? 'danger' : 'success'" icon="exclamation-triangle" />
        <x-stat-card label="Total affiché" :value="$differences->total()" color="primary" icon="scale" />
    </div>

    <x-card :padding="false">
        <x-toolbar>
            <x-slot:filters>
                <x-form.select wire:model.live="typeFilter" aria-label="Filtrer par type">
                    <option value="">Type : Tous</option>
                    @foreach ($types as $t)
                        <option value="{{ $t->value }}">{{ $t->label() }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select wire:model.live="statusFilter" aria-label="Filtrer par statut">
                    <option value="">Statut : Tous</option>
                    <option value="detected">Détecté</option>
                    <option value="analyzing">À analyser</option>
                    <option value="justified">Justifié</option>
                    <option value="regularized">Régularisé</option>
                    <option value="closed">Clôturé</option>
                </x-form.select>
                <x-form.select wire:model.live="severityFilter" aria-label="Filtrer par gravité">
                    <option value="">Gravité : Toutes</option>
                    <option value="medium">Moyenne</option>
                    <option value="high">Élevée</option>
                    <option value="critical">Critique</option>
                </x-form.select>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Référence</th>
                        <th>Rapprochement</th>
                        <th>Nature de l'écart</th>
                        <th class="num">Attendu</th>
                        <th class="num">Constaté</th>
                        <th class="num">Différence</th>
                        <th>Gravité</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($differences as $diff)
                        <tr wire:key="diff-{{ $diff->id }}">
                            <td class="font-mono text-xs">{{ $diff->reference }}</td>
                            <td>{{ $diff->typeEnum()?->label() ?? $diff->reconciliation_type }}</td>
                            <td class="text-muted">{{ $diff->description }}</td>
                            <td class="num">@money($diff->expected_amount)</td>
                            <td class="num">@money($diff->observed_amount)</td>
                            <td class="num font-semibold">@money($diff->difference_amount)</td>
                            <td><x-badge-statut :status="$diff->severity" /></td>
                            <td><x-badge-statut :status="$diff->status" /></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-0!">
                                <x-empty-state icon="scale" title="Aucun écart"
                                    description="Aucun écart de rapprochement dans votre périmètre. Lancez le rapprochement pour actualiser." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$differences" label="écarts" />
        </x-slot:footer>
    </x-card>
</div>
