<div>
    <x-page-header
        title="Expression de besoins"
        description="Consultez, ajoutez et suivez toutes les expressions de besoins."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Chaîne de la dépense', 'url' => route('depense.overview')],
            ['label' => 'Expression de besoins'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="download">Exporter</x-button>
            <x-button variant="secondary" icon="upload">Importer</x-button>
            @can('needs.create')
                <x-button icon="plus" :href="route('depense.besoins.create')" wire:navigate>Nouvelle expression</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('info'))
        <div class="mb-4"><x-alert variant="info" dismissible>{{ session('info') }}</x-alert></div>
    @endif

    @if ($showOrgScopeWarning ?? false)
        <div class="mb-4">
            <x-alert variant="warning" dismissible>
                Aucune affectation organisationnelle active n'est rattachée à votre compte. Vous ne verrez que vos propres expressions de besoin.
                Contactez l'administrateur pour une affectation au poste et à la structure (ex. Service Études et Développement — DSG-DSI-SED).
            </x-alert>
        </div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
        <x-stat-card label="Total" :value="$stats['total']" color="primary" icon="document" />
        <x-stat-card label="Validées" :value="$stats['ok']" color="success" icon="check-circle" />
        <x-stat-card label="En cours" :value="$stats['pending']" color="warning" icon="clock" />
        <x-stat-card label="Rejetées" :value="$stats['rejected']" color="danger" icon="x-circle" />
        <x-stat-card label="Montant total" :value="\App\Support\Format::money($stats['amount'])" sub="FCFA" color="violet" icon="wallet" />
        <x-stat-card label="Taux" :value="\App\Support\Format::percent($stats['rate'], 1)" color="teal" icon="chart" :progress="$stats['rate']" />
    </div>

    {{-- Répartition du portefeuille de besoins par rattachement PAP (montants estimés). --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat-card label="PAP" :value="\App\Support\Format::money($papSplit->get('aligned')?->amount ?? 0)"
            :sub="'FCFA · '.($papSplit->get('aligned')?->n ?? 0).' besoin(s)'" color="violet" icon="flow" />
        <x-stat-card label="Hors-PAP" :value="\App\Support\Format::money($papSplit->get('off_pap')?->amount ?? 0)"
            :sub="'FCFA · '.($papSplit->get('off_pap')?->n ?? 0).' besoin(s)'" color="primary" icon="database" />
        <x-stat-card label="Mixte" :value="\App\Support\Format::money($papSplit->get('mixed')?->amount ?? 0)"
            :sub="'FCFA · '.($papSplit->get('mixed')?->n ?? 0).' besoin(s)'" color="warning" icon="flow" />
    </div>


    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (référence, objet)…" />
            <x-slot:filters>
                <x-form.select wire:model.live="scopeFilter">
                    <option value="">Vue : Toutes</option>
                    <option value="my_drafts">Mes brouillons</option>
                    <option value="mine">Mes états de besoin</option>
                    <option value="my_service">Mon service</option>
                    <option value="my_direction">Ma direction</option>
                    <option value="pending_action">En attente de mon action</option>
                    <option value="returned">Retournés pour correction</option>
                    <option value="submitted">Soumis</option>
                    <option value="approved">Validés</option>
                    <option value="rejected">Rejetés</option>
                    <option value="cancelled">Annulés</option>
                </x-form.select>
                <x-form.select wire:model.live="statusFilter">
                    <option value="">Statut : Tous</option>
                    <option value="draft">Brouillon</option>
                    <option value="incomplete">Incomplet</option>
                    <option value="submitted">Soumis</option>
                    <option value="in_review">En validation</option>
                    <option value="returned">Retourné</option>
                    <option value="awaiting_completion">En attente de complément</option>
                    <option value="approved">Approuvé</option>
                    <option value="transformed">Transformé</option>
                    <option value="rejected">Rejeté</option>
                    <option value="cancelled">Annulé</option>
                    <option value="closed">Clôturé</option>
                </x-form.select>
                <x-form.select wire:model.live="papFilter">
                    <option value="">Rattachement : Tous</option>
                    <option value="aligned">PAP</option>
                    <option value="off_pap">Hors-PAP</option>
                    <option value="mixed">Mixte</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="$set('search',''); $set('statusFilter',''); $set('scopeFilter',''); $set('papFilter','')">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        @if ($needs->isEmpty())
            <x-empty-state icon="document" title="Aucune expression de besoin"
                description="Aucune expression ne correspond à votre recherche. Créez-en une pour commencer.">
                @can('needs.create')
                    <x-button icon="plus" :href="route('depense.besoins.create')" wire:navigate>Nouvelle expression</x-button>
                @endcan
            </x-empty-state>
        @else
            {{-- Desktop / tablette : tableau (le contenu tient dans le cadre, pas de scroll horizontal) --}}
            <div class="hidden md:block">
                <table class="gb-table w-full">
                    <thead>
                        <tr>
                            <th>N° / Code</th>
                            <th>Objet</th>
                            <th class="hidden lg:table-cell">Structure</th>
                            <th class="hidden lg:table-cell">Auteur</th>
                            <th class="hidden xl:table-cell">Rattachement</th>
                            <th>Priorité</th>
                            <th class="num">Montant</th>
                            <th>Statut</th>
                            <th class="hidden lg:table-cell">Pièces</th>
                            <th class="hidden lg:table-cell">Modifié le</th>
                            <th class="num">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($needs as $need)
                            <tr wire:key="need-{{ $need->id }}">
                                <td>
                                    <a href="{{ route('depense.besoins.show', $need) }}" wire:navigate
                                       class="focus-ring rounded font-semibold text-primary-700 hover:underline">{{ $need->reference }}</a>
                                </td>
                                <td class="max-w-[18rem] truncate text-ink">{{ $need->subject }}</td>
                                <td class="hidden text-muted lg:table-cell">{{ $need->organizationUnit?->short_label ?? '—' }}</td>
                                <td class="hidden text-muted lg:table-cell">{{ $need->requester?->display_name ?? '—' }}</td>
                                <td class="hidden xl:table-cell">
                                    @php $pa = $need->papAlignment(); @endphp
                                    @if ($pa)<x-badge :variant="$pa->color()">{{ $pa->label() }}</x-badge>@else<span class="text-sm text-muted-soft">—</span>@endif
                                </td>
                                <td><x-badge-type :type="$need->priority" /></td>
                                <td class="num whitespace-nowrap">@montant($need->estimated_amount)</td>
                                <td><x-badge-statut :status="$need->status" /></td>
                                <td class="hidden text-center text-muted lg:table-cell">{{ $need->attachments_count ?? 0 }}</td>
                                <td class="hidden whitespace-nowrap text-muted lg:table-cell">@dateHeureFr($need->updated_at)</td>
                                <td>
                                    <div class="flex justify-end items-center gap-2">
                                        @can('editViaForm', $need)
                                            <a href="{{ route('depense.besoins.edit', $need) }}" wire:navigate
                                               class="focus-ring inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border text-muted transition hover:bg-canvas"
                                               aria-label="Modifier ce besoin">
                                                <x-icon name="pencil" class="h-4 w-4" />
                                            </a>
                                        @elseif(Gate::check('correct', $need))
                                            <a href="{{ route('depense.besoins.correct', $need) }}" wire:navigate
                                               class="focus-ring inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border text-muted transition hover:bg-canvas"
                                               aria-label="Corriger ce besoin">
                                                <x-icon name="pencil-square" class="h-4 w-4" />
                                            </a>
                                        @endcan
                                        <x-besoin-actions :need="$need" />
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile : liste en cartes (pas de tableau) --}}
            <div class="divide-y divide-border md:hidden">
                @foreach ($needs as $need)
                    <div class="p-4" wire:key="ndc-{{ $need->id }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <a href="{{ route('depense.besoins.show', $need) }}" wire:navigate
                                   class="focus-ring rounded text-sm font-semibold text-primary-700 hover:underline">{{ $need->reference }}</a>
                                <p class="mt-0.5 line-clamp-2 text-sm text-ink">{{ $need->subject }}</p>
                            </div>
                            <x-besoin-actions :need="$need" />
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs">
                            <x-badge-statut :status="$need->status" />
                            @php $pa = $need->papAlignment(); @endphp
                            @if ($pa)<x-badge :variant="$pa->color()">{{ $pa->label() }}</x-badge>@endif
                            <x-badge-type :type="$need->priority" />
                            @if ($need->organizationUnit?->short_label)
                                <span class="text-muted-soft">{{ $need->organizationUnit->short_label }}</span>
                            @endif
                            <span class="ml-auto num font-semibold text-ink">@montant($need->estimated_amount)</span>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($needs instanceof \Illuminate\Contracts\Pagination\Paginator)
            <x-slot:footer>
                <x-pagination :paginator="$needs" label="expressions" />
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

    <x-modal :feedback="$modalFeedback ?? null" :show="$showReasonModal" close="$set('showReasonModal', false)" :title="$reasonAction === 'reject' ? 'Rejeter le besoin' : 'Retourner pour correction'" size="md">
        <p class="mb-3 text-sm text-muted">
            {{ $reasonAction === 'reject'
                ? 'Ce rejet est définitif. Précisez le motif communiqué au demandeur.'
                : 'Le besoin repart au demandeur pour correction. Précisez ce qui doit être corrigé.' }}
        </p>
        <x-form.textarea label="Motif" name="reasonText" rows="4" required wire:model="reasonText"
            placeholder="Motif obligatoire (min. 3 caractères)" />
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showReasonModal', false)">Annuler</x-button>
            <x-button :variant="$reasonAction === 'reject' ? 'danger' : 'secondary'" wire:click="confirmReason" icon="check">
                Confirmer
            </x-button>
        </x-slot:footer>
    </x-modal>
</div>
