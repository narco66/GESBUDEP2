<div>
    <x-page-header
        title="Gestion documentaire (GED)"
        description="Référentiel des pièces et documents — exercice {{ $exercise?->fiscal_year ?? '—' }}"
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Documents']]"
    />

    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box>
        </div>
    @endif

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher un document (titre)…" />
            <x-slot:filters>
                <x-button variant="ghost" icon="refresh" wire:click="$set('search','')">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Titre</th>
                        <th>Type</th>
                        <th class="num">Version</th>
                        <th>Fichier</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($documents as $doc)
                        <tr wire:key="doc-{{ $doc->id }}">
                            <td class="font-medium text-ink">{{ $doc->title }}</td>
                            <td>
                                @if ($doc->documentType?->label)
                                    <x-badge-type :type="$doc->documentType->label" />
                                @else
                                    <span class="text-muted-soft">—</span>
                                @endif
                            </td>
                            <td class="num">v{{ $doc->current_version_no }}</td>
                            <td class="text-muted">
                                <span class="inline-flex items-center gap-2">
                                    <x-icon name="document" class="h-4 w-4 text-muted-soft" />
                                    <span class="truncate">{{ $doc->latestVersion()?->original_name ?? '—' }}</span>
                                </span>
                            </td>
                            <td><x-badge-statut :status="$doc->status" /></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-0!">
                                <x-empty-state icon="document" title="Aucun document"
                                    description="Aucun document ne correspond à votre recherche pour cet exercice." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$documents" label="documents" />
        </x-slot:footer>
    </x-card>
</div>
