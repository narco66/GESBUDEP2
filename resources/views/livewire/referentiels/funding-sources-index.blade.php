<div>
    <x-page-header
        title="Sources de financement"
        description="Consultez, ajoutez et gérez les sources de financement de la CEEAC."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Référentiels financiers'], ['label' => 'Sources de financement']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="upload">Importer</x-button>
            @can('funding_sources.manage')
                <x-button wire:click="openCreate" icon="plus">Nouvelle source</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Total des sources" :value="$stats['total']" sub="Sources créées" color="primary" icon="database" />
        <x-stat-card label="Actives" :value="$stats['active']" sub="En service" color="success" icon="check-circle" />
        <x-stat-card label="Inactives" :value="$stats['inactive']" sub="Hors service" color="warning" icon="x-circle" />
        <x-stat-card label="Montant prévisionnel" :value="$stats['planned']" color="violet" icon="wallet" />
    </div>

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher une source (code, libellé)…" />
            <x-slot:filters>
                <x-form.select wire:model.live="filterStatus">
                    <option value="">Statut : Tous</option>
                    <option value="active">Actif</option>
                    <option value="inactive">Inactif</option>
                </x-form.select>
                <x-form.select wire:model.live="filterType">
                    <option value="">Type : Tous</option>
                    <option value="internal">Interne</option>
                    <option value="external">Externe</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="$set('search',''); $set('filterStatus',''); $set('filterType','')">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Libellé</th>
                        <th>Type</th>
                        <th>Devise</th>
                        <th class="num">Montant prévisionnel</th>
                        <th>Statut</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sources as $source)
                        <tr wire:key="src-{{ $source->id }}">
                            <td class="font-semibold text-primary-700">{{ $source->code }}</td>
                            <td class="text-ink">{{ $source->label }}</td>
                            <td><x-badge-type :type="$source->type" /></td>
                            <td class="text-muted">{{ $source->currency?->code }}</td>
                            <td class="num">@montant($source->planned_amount)</td>
                            <td><x-badge-statut :status="$source->status" /></td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('funding_sources.manage')
                                        <button type="button" wire:click="openEdit('{{ $source->id }}')" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700" aria-label="Modifier">
                                            <x-icon name="pencil" class="h-4 w-4" />
                                        </button>
                                        <button type="button" wire:click="delete('{{ $source->id }}')" wire:confirm="Supprimer définitivement cette source de financement ?" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-danger-50 hover:text-danger-600" aria-label="Supprimer">
                                            <x-icon name="x" class="h-4 w-4" />
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-0!">
                                <x-empty-state icon="database" title="Aucune source de financement"
                                    description="Aucune source ne correspond à votre recherche. Ajoutez-en une pour commencer.">
                                    @can('funding_sources.manage')
                                        <x-button wire:click="openCreate" icon="plus">Nouvelle source</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$sources" label="sources" />
        </x-slot:footer>
    </x-card>

    <x-modal :feedback="$modalFeedback ?? null" :show="$showModal" :title="$editingId ? 'Modifier la source' : 'Nouvelle source de financement'" size="lg">
        <div class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input label="Code" name="code" required wire:model="code" placeholder="Ex : RP-CEEAC" />
                <x-form.select label="Type" name="type" required wire:model="type">
                    <option value="internal">Interne</option>
                    <option value="external">Externe</option>
                </x-form.select>
            </div>
            <x-form.input label="Libellé" name="label" required wire:model="label" placeholder="Ex : Ressources propres CEEAC" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select label="Devise" name="currency_id" required wire:model="currency_id">
                    @foreach ($currencies as $currency)
                        <option value="{{ $currency->id }}">{{ $currency->code }} — {{ $currency->label }}</option>
                    @endforeach
                </x-form.select>
                <x-form.montant label="Montant prévisionnel" name="planned_amount" required wire:model="planned_amount" />
            </div>
            <x-form.select label="Statut" name="status" wire:model="status">
                <option value="active">Actif</option>
                <option value="inactive">Inactif</option>
            </x-form.select>
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check">Enregistrer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
