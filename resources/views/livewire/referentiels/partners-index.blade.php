<div>
    <x-page-header
        title="Partenaires techniques et financiers"
        description="Consultez et gérez les partenaires techniques et financiers de la CEEAC."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Référentiels financiers'], ['label' => 'Partenaires techniques']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="upload">Importer</x-button>
            @can('partners.manage')
                <x-button wire:click="openCreate" icon="plus">Nouveau partenaire</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Total des partenaires" :value="$stats['total']" sub="Partenaires enregistrés" color="primary" icon="users" />
        <x-stat-card label="Actifs" :value="$stats['active']" sub="En relation" color="success" icon="check-circle" />
        <x-stat-card label="Inactifs" :value="$stats['inactive']" sub="Relation suspendue" color="warning" icon="x-circle" />
    </div>

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher un partenaire (code, nom, pays)…" />
            <x-slot:filters>
                <x-form.select wire:model.live="filterType">
                    <option value="">Type : Tous</option>
                    <option value="bilateral">Bilatéral</option>
                    <option value="multilateral">Multilatéral</option>
                    <option value="onu">ONU</option>
                    <option value="partner">Partenaire</option>
                </x-form.select>
                <x-form.select wire:model.live="filterStatus">
                    <option value="">Statut : Tous</option>
                    <option value="active">Actif</option>
                    <option value="inactive">Inactif</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="$set('search',''); $set('filterStatus',''); $set('filterType','')">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Nom / Raison sociale</th>
                        <th>Type</th>
                        <th>Pays</th>
                        <th>Statut</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($partners as $partner)
                        <tr wire:key="ptf-{{ $partner->id }}">
                            <td class="font-semibold text-primary-700">{{ $partner->code }}</td>
                            <td class="text-ink">{{ $partner->legal_name }}</td>
                            <td><x-badge-type :type="$partner->type" /></td>
                            <td class="text-muted">
                                <span class="inline-flex items-center gap-1.5">
                                    <x-icon name="flow" class="h-4 w-4 text-muted-soft" />
                                    {{ $partner->country_label ?: ($partner->country_code ?: '—') }}
                                </span>
                            </td>
                            <td><x-badge-statut :status="$partner->status" /></td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('partners.manage')
                                        <button type="button" wire:click="openEdit('{{ $partner->id }}')" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700" aria-label="Modifier">
                                            <x-icon name="pencil" class="h-4 w-4" />
                                        </button>
                                        <button type="button" wire:click="delete('{{ $partner->id }}')" wire:confirm="Supprimer définitivement ce partenaire ?" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-danger-50 hover:text-danger-600" aria-label="Supprimer">
                                            <x-icon name="x" class="h-4 w-4" />
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-0!">
                                <x-empty-state icon="users" title="Aucun partenaire"
                                    description="Aucun partenaire ne correspond à votre recherche.">
                                    @can('partners.manage')
                                        <x-button wire:click="openCreate" icon="plus">Nouveau partenaire</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$partners" label="partenaires" />
        </x-slot:footer>
    </x-card>

    <x-modal :feedback="$modalFeedback ?? null" :show="$showModal" :title="$editingId ? 'Modifier le partenaire' : 'Nouveau partenaire'" size="lg">
        <div class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input label="Code" name="code" required wire:model="code" placeholder="Ex : PTF-BAD" />
                <x-form.select label="Type" name="type" required wire:model="type">
                    <option value="bilateral">Bilatéral</option>
                    <option value="multilateral">Multilatéral</option>
                    <option value="onu">ONU</option>
                    <option value="partner">Partenaire</option>
                </x-form.select>
            </div>
            <x-form.input label="Nom / Raison sociale" name="legal_name" required wire:model="legal_name" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input label="Code pays" name="country_code" wire:model="country_code" maxlength="3" placeholder="Ex : ZA" />
                <x-form.input label="Pays" name="country_label" wire:model="country_label" placeholder="Ex : Afrique du Sud" />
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
