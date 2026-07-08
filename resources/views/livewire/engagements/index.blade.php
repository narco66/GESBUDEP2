<div>
    <x-page-header
        title="Engagements"
        description="Consultez, gérez et suivez tous les engagements."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Engagements'],
        ]"
    >
        <x-slot:actions>
            @can('commitments.create')
                <x-button wire:click="openCreate" icon="plus">Nouvel engagement</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
        <x-stat-card label="Total" :value="$stats['total']" color="primary" icon="briefcase" />
        <x-stat-card label="Validés" :value="$stats['ok']" color="success" icon="check-circle" />
        <x-stat-card label="En attente" :value="$stats['pending']" color="warning" icon="clock" />
        <x-stat-card label="Rejetés" :value="$stats['rejected']" color="danger" icon="x-circle" />
        <x-stat-card label="Montant engagé" :value="\App\Support\Format::money($stats['amount'])" sub="FCFA" color="violet" icon="wallet" />
        <x-stat-card label="Taux" :value="\App\Support\Format::percent($stats['rate'], 1)" color="teal" icon="chart" :progress="$stats['rate']" />
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <x-stat-card label="Dégagé (crédits libérés)" :value="\App\Support\Format::money($degage)" sub="FCFA" color="amber" icon="scissors" />
        <x-stat-card label="Réservations à échéance (≤ 30 j)" :value="$expiringSoon" sub="engagements non visés" :color="$expiringSoon > 0 ? 'danger' : 'teal'" icon="clock" />
    </div>


    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box>
        </div>
    @endif

    @unless ($exercise)
        <div class="mb-4">
            <x-info-box icon="exclamation" title="Aucun exercice courant">
                Aucun exercice budgétaire n'est actuellement ouvert. Les engagements s'affichent une fois un exercice actif défini.
            </x-info-box>
        </div>
    @endunless

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (référence, besoin)…" aria-label="Rechercher un engagement" />
            <x-slot:filters>
                <x-form.select wire:model.live="statusFilter" aria-label="Filtrer par statut">
                    <option value="">Statut : Tous</option>
                    <option value="draft">Brouillon</option>
                    <option value="reserved">Réservé</option>
                    <option value="in_control">En contrôle</option>
                    <option value="submitted">Soumis</option>
                    <option value="budget_control">Contrôle budgétaire</option>
                    <option value="returned">Retourné</option>
                    <option value="approved">Validé</option>
                    <option value="reduced">Réduit</option>
                    <option value="rejected">Rejeté</option>
                    <option value="visa_refused">Visa refusé</option>
                    <option value="cancelled">Annulé</option>
                </x-form.select>
                <x-form.select wire:model.live="typeFilter" aria-label="Filtrer par type d'engagement">
                    <option value="">Type : Tous</option>
                    @foreach ($engagementTypes as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select wire:model.live="kindFilter" aria-label="Filtrer par nature">
                    <option value="">Nature : Toutes</option>
                    <option value="initial">Initial</option>
                    <option value="partial">Partiel</option>
                    <option value="complement">Complémentaire</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="resetFilters">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>N° Engagement</th>
                        <th>Objet</th>
                        <th>Tiers / Fournisseur</th>
                        <th>Type</th>
                        <th>Nature</th>
                        <th class="num">Montant</th>
                        <th>Statut</th>
                        <th class="num">Étape</th>
                        <th>Date</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($commitments as $commitment)
                        <tr wire:key="cmt-{{ $commitment->id }}">
                            <td>
                                <a href="{{ route('depense.engagements.show', $commitment) }}"
                                   class="focus-ring rounded font-semibold text-primary-700 hover:underline">
                                    {{ $commitment->reference }}
                                </a>
                            </td>
                            <td class="text-ink">{{ \Illuminate\Support\Str::limit($commitment->need?->subject, 48) ?: '—' }}</td>
                            <td class="text-ink-soft">{{ $commitment->thirdParty?->legal_name ?? '—' }}</td>
                            <td>
                                @if ($commitment->engagement_type)
                                    <span class="text-sm text-ink">{{ $engagementTypes[$commitment->engagement_type] ?? $commitment->engagement_type }}</span>
                                @elseif ($commitment->commitment_type)
                                    <x-badge-type :type="$commitment->commitment_type" />
                                @else
                                    <span class="text-muted-soft">—</span>
                                @endif
                            </td>
                            <td>
                                @php($kindLabels = ['initial' => 'Initial', 'partial' => 'Partiel', 'complement' => 'Complémentaire'])
                                <span @class([
                                    'inline-flex rounded-full px-2 py-0.5 text-xs font-medium',
                                    'bg-canvas text-muted' => $commitment->engagement_kind === 'initial',
                                    'bg-primary-50 text-primary-700' => $commitment->engagement_kind === 'partial',
                                    'bg-violet-50 text-violet-700' => $commitment->engagement_kind === 'complement',
                                ])>{{ $kindLabels[$commitment->engagement_kind] ?? 'Initial' }}</span>
                            </td>
                            <td class="num font-medium">
                                @montant($commitment->total_amount)
                                @if ((float) $commitment->reduced_amount > 0)
                                    <span class="block text-xs font-normal text-warning-700">net @montant($commitment->netEngagedAmount())</span>
                                @endif
                            </td>
                            <td><x-badge-statut :status="$commitment->status" /></td>
                            <td class="num text-muted">{{ $commitment->current_step }}/5</td>
                            <td class="text-muted">{{ $commitment->commitment_date ? \App\Support\Format::dateFr($commitment->commitment_date) : '—' }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('depense.engagements.show', $commitment) }}"
                                       class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700" aria-label="Consulter l'engagement">
                                        <x-icon name="eye" class="h-4 w-4" />
                                    </a>

                                    @if (in_array($commitment->status, ['draft', 'in_control']))
                                        @can('commitments.reserve')
                                            <x-button size="sm" variant="success" icon="wallet"
                                                      wire:click="reserve('{{ $commitment->id }}')"
                                                      wire:confirm="Confirmer la réservation des crédits ?">
                                                Réserver
                                            </x-button>
                                        @endcan
                                    @endif

                                    @if ($commitment->status === 'reserved')
                                        <x-button size="sm" variant="primary" icon-trailing="arrow-right"
                                                  :href="route('depense.engagements.show', $commitment)">
                                            Continuer
                                        </x-button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="p-0!">
                                <x-empty-state icon="flow" title="Aucun engagement"
                                    description="Aucun engagement ne correspond à votre recherche pour cet exercice.">
                                    @can('commitments.create')
                                        <x-button wire:click="openCreate" icon="plus">Nouvel engagement</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($commitments instanceof \Illuminate\Contracts\Pagination\Paginator)
            <x-slot:footer>
                <x-pagination :paginator="$commitments" label="engagements" />
            </x-slot:footer>
        @endif
    </x-card>

        @if (!empty($statusChart['labels']))
        <div class="mt-6">
            <x-card title="Répartition par statut" accent>
                <div class="mx-auto max-w-md">
                    <x-chart type="doughnut" :labels="$statusChart['labels']" :datasets="[['data' => $statusChart['data']]]" :height="260" />
                </div>
            </x-card>
        </div>
    @endif

<x-modal :feedback="$modalFeedback ?? null" :show="$showModal" title="Nouvel engagement" size="lg">
        <div class="space-y-4">
            <x-form.select label="Besoin approuvé" name="need_id" required wire:model="need_id"
                           help="Sélectionnez un besoin approuvé non encore engagé.">
                <option value="">— Sélectionner —</option>
                @foreach ($approvedNeeds as $need)
                    <option value="{{ $need->id }}">
                        {{ $need->reference }} — {{ \Illuminate\Support\Str::limit($need->subject, 60) }} (@montant($need->estimated_amount))
                    </option>
                @endforeach
            </x-form.select>
            @if ($approvedNeeds->isEmpty())
                <x-info-box icon="exclamation" title="Aucun besoin disponible">
                    Aucun besoin approuvé n'est disponible pour l'engagement.
                </x-info-box>
            @endif

            <x-form.select label="Fournisseur / Tiers" name="third_party_id" required wire:model="third_party_id">
                <option value="">— Sélectionner —</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}">{{ $supplier->code }} — {{ $supplier->legal_name }}</option>
                @endforeach
            </x-form.select>

            <x-form.input type="number" step="0.01" min="0" label="Montant à engager (facultatif)" name="engage_amount"
                          wire:model="engage_amount"
                          help="Laissez vide pour engager la totalité du solde restant. Renseignez un montant inférieur pour un engagement partiel." />
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check">Créer l'engagement</x-button>
        </x-slot:footer>
    </x-modal>
</div>
