<div>
    <x-page-header
        title="Suivi des dossiers"
        description="Chronologie de bout en bout de chaque dossier de dépense, du besoin au paiement."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Suivi, Rapprochement & Reporting'],
            ['label' => 'Dossiers'],
        ]"
    />

    @php($stepMeta = [
        'need' => ['Besoins', 'inbox'], 'commitment' => ['Engagements', 'lock-closed'],
        'liquidation' => ['Liquidations', 'calculator'], 'payment_order' => ['Ordonnancements', 'document-check'],
        'payment' => ['Paiements', 'banknotes'],
    ])
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ($stepMeta as $key => [$label, $icon])
            <x-stat-card :label="$label" :value="array_sum($pipeline[$key] ?? [])" color="primary" :icon="$icon" />
        @endforeach
    </div>

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (référence, objet, bénéficiaire)…" aria-label="Rechercher un dossier" />
            <x-slot:filters>
                <x-form.select wire:model.live="statusFilter" aria-label="Filtrer par statut">
                    <option value="">Statut : Tous</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}">{{ $st->label() }}</option>
                    @endforeach
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="resetFilters">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Référence</th>
                        <th>Objet</th>
                        <th>Structure</th>
                        <th>Statut</th>
                        <th class="num">Montant estimé</th>
                        <th class="num">Engagements</th>
                        <th class="num">Chronologie</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($dossiers as $need)
                        <tr wire:key="dossier-{{ $need->id }}">
                            <td><a href="{{ route('suivi.dossiers.show', $need) }}" class="focus-ring rounded font-semibold text-primary-700 hover:underline">{{ $need->reference }}</a></td>
                            <td class="text-ink">{{ \Illuminate\Support\Str::limit($need->subject, 60) }}</td>
                            <td class="text-muted">{{ $need->organizationUnit?->name ?? '—' }}</td>
                            <td><x-badge-statut :status="$need->status" /></td>
                            <td class="num">@money($need->estimated_amount)</td>
                            <td class="num text-muted">{{ $need->commitments_count }}</td>
                            <td class="num">
                                <a href="{{ route('suivi.dossiers.show', $need) }}"
                                   class="focus-ring inline-flex items-center gap-1 rounded-lg border border-border px-2 py-1 text-xs text-muted hover:bg-canvas hover:text-primary-700">
                                    <x-icon name="clock" class="h-4 w-4" /> Voir
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-0!">
                                <x-empty-state icon="inbox" title="Aucun dossier"
                                    description="Aucun dossier ne correspond à votre recherche dans votre périmètre." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$dossiers" label="dossiers" />
        </x-slot:footer>
    </x-card>
</div>
