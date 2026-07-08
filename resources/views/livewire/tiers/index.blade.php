<div>
    <x-page-header
        title="Tiers"
        description="Référentiel centralisé des fournisseurs, bénéficiaires, partenaires et créanciers."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Référentiels'],
            ['label' => 'Tiers'],
        ]"
    >
        <x-slot:actions>
            @can('tiers.export')
                <x-button variant="secondary" icon="download" :href="route('referentiels.tiers.export.csv')">Exporter (CSV)</x-button>
            @endcan
            @can('tiers.create')
                <x-button icon="plus" wire:click="openCreate">Nouveau tiers</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4"><x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box></div>
    @endif
    @if (session('error'))
        <div class="mb-4"><x-alert variant="danger">{{ session('error') }}</x-alert></div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ($synthesis as $s)
            <x-stat-card :label="$s['label']" :value="$s['value']" :color="$s['color']" :icon="$s['icon']" />
        @endforeach
    </div>

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (code, raison, fiscal, courriel)…" aria-label="Rechercher un tiers" />
            <x-slot:filters>
                <x-form.select wire:model.live="statusFilter" aria-label="Filtrer par statut">
                    <option value="">Statut : Tous</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}">{{ $st->label() }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select wire:model.live="riskFilter" aria-label="Filtrer par risque">
                    <option value="">Risque : Tous</option>
                    <option value="low">Faible</option>
                    <option value="normal">Normal</option>
                    <option value="medium">Moyen</option>
                    <option value="high">Élevé</option>
                    <option value="critical">Critique</option>
                </x-form.select>
                <x-form.select wire:model.live="categoryFilter" aria-label="Filtrer par catégorie">
                    <option value="">Catégorie : Toutes</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->label }}</option>
                    @endforeach
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="resetFilters">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Raison sociale / Nom</th>
                        <th>Type</th>
                        <th>Pays</th>
                        <th>Identifiant fiscal</th>
                        <th>Statut</th>
                        <th>Risque</th>
                        <th class="num">Pièces</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tiers as $tp)
                        <tr wire:key="tp-{{ $tp->id }}">
                            <td>
                                <a href="{{ route('referentiels.tiers.show', $tp) }}" class="focus-ring rounded font-semibold text-primary-700 hover:underline">{{ $tp->code }}</a>
                            </td>
                            <td class="text-ink">{{ $tp->displayName() }}</td>
                            <td class="text-muted">{{ \Illuminate\Support\Str::of($tp->type)->headline() }}</td>
                            <td class="text-muted">{{ $tp->country_label ?? $tp->country_code ?? '—' }}</td>
                            <td class="text-muted">{{ $tp->tax_id ?? '—' }}</td>
                            <td><x-badge-statut :status="$tp->status" /></td>
                            <td><x-badge-statut :status="$tp->risk_level" /></td>
                            <td class="num text-muted">{{ $tp->bank_accounts_count }} cpt · {{ $tp->documents_count }} doc</td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('referentiels.tiers.show', $tp) }}"
                                       class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700" aria-label="Consulter">
                                        <x-icon name="eye" class="h-4 w-4" />
                                    </a>
                                    @if (in_array($tp->status, ['draft', 'incomplete', 'awaiting_completion', 'rejected']))
                                        @can('tiers.qualify')
                                            <x-button size="sm" variant="secondary" wire:click="submit('{{ $tp->id }}')">Soumettre</x-button>
                                        @endcan
                                    @elseif (in_array($tp->status, ['qualified', 'in_verification']))
                                        @can('tiers.validate')
                                            <x-button size="sm" variant="success" wire:click="validateTier('{{ $tp->id }}')">Valider</x-button>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="p-0!">
                                <x-empty-state icon="users" title="Aucun tiers"
                                    description="Aucun tiers ne correspond à votre recherche. Créez un fournisseur ou un bénéficiaire pour commencer.">
                                    @can('tiers.create')
                                        <x-button icon="plus" wire:click="openCreate">Nouveau tiers</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($tiers instanceof \Illuminate\Contracts\Pagination\Paginator)
            <x-slot:footer>
                <x-pagination :paginator="$tiers" label="tiers" />
            </x-slot:footer>
        @endif
    </x-card>

    <x-modal :feedback="$modalFeedback ?? null" :show="$showModal" title="Nouveau tiers" size="lg">
        <div class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select label="Type" name="type" wire:model="type">
                    <option value="supplier">Fournisseur</option>
                    <option value="service_provider">Prestataire</option>
                    <option value="consultant">Consultant</option>
                    <option value="beneficiary">Bénéficiaire</option>
                    <option value="partner">Partenaire</option>
                    <option value="public_body">Organisme public</option>
                    <option value="bank">Banque</option>
                    <option value="other">Autre</option>
                </x-form.select>
                <label class="mt-7 inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="is_person" class="rounded border-border" /> Personne physique
                </label>
            </div>
            <x-form.input label="Raison sociale / Nom" name="legal_name" required wire:model="legal_name" />
            <div class="grid gap-4 sm:grid-cols-3">
                <x-form.input label="Identifiant fiscal" name="tax_id" wire:model="tax_id" />
                <x-form.input label="Courriel" name="email" type="email" wire:model="email" />
                <x-form.input label="Téléphone" name="phone" wire:model="phone" />
            </div>
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check">Créer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
