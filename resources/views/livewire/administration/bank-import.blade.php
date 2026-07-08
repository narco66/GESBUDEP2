<div>
    <x-page-header title="Import relevé bancaire" description="Rapprochement automatique par référence bancaire (CSV)"
        :breadcrumbs="[
            ['label' => 'Intégrations', 'url' => route('administration.integrations')],
            ['label' => 'Import relevé'],
        ]" />

    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Rapprochement terminé">{{ session('success') }}</x-info-box>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Assistant d'import --}}
        <x-card title="Importer un relevé" accent>
            <div class="space-y-5">
                <x-info-box title="Format CSV attendu">
                    Colonnes <code class="rounded bg-surface px-1 py-0.5 font-mono text-xs">référence_bancaire,montant</code> (en-tête optionnel).
                    Les paiements exécutés dont la référence correspond seront rapprochés automatiquement.
                </x-info-box>

                <x-form.dropzone name="statementFile" label="Fichier relevé" wire:model="statementFile"
                    accept=".csv,.txt" hint="Formats acceptés : CSV, TXT (max. 2 Mo)">
                    <div wire:loading wire:target="statementFile" class="flex items-center gap-2 rounded-lg border border-border bg-canvas-subtle px-3 py-2 text-sm text-muted">
                        <x-icon name="refresh" class="h-4 w-4 animate-spin" />
                        Chargement du fichier…
                    </div>
                    @if ($statementFile)
                        <div wire:loading.remove wire:target="statementFile" class="flex items-center gap-3 rounded-lg border border-border bg-surface px-3 py-2.5">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary-700">
                                <x-icon name="document" class="h-5 w-5" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-ink">{{ $statementFile->getClientOriginalName() }}</p>
                                <p class="text-xs text-muted">Prêt à être rapproché</p>
                            </div>
                            <x-badge variant="success" dot>Chargé</x-badge>
                        </div>
                    @endif
                </x-form.dropzone>

                <x-button icon="check" wire:click="import" wire:loading.attr="disabled" wire:target="import">
                    <span wire:loading.remove wire:target="import">Importer et rapprocher</span>
                    <span wire:loading wire:target="import">Traitement…</span>
                </x-button>
            </div>
        </x-card>

        {{-- Résultat du rapprochement --}}
        <x-card title="Résultat du rapprochement" accent>
            @if ($result)
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-stat-card label="Paiements rapprochés" :value="$result['matched']" color="success" icon="check-circle" />
                    <x-stat-card label="Non trouvés" :value="$result['unmatched']" color="warning" icon="exclamation" />
                </div>

                @if ($result['errors'])
                    <div class="mt-4">
                        <p class="mb-2 flex items-center gap-1.5 text-[13px] font-semibold text-danger-700">
                            <x-icon name="x-circle" class="h-4 w-4" />
                            Erreurs détectées
                        </p>
                        <ul class="max-h-48 space-y-1 overflow-y-auto rounded-lg border border-border bg-canvas-subtle p-3">
                            @foreach ($result['errors'] as $err)
                                <li class="text-xs text-ink">{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @else
                <x-empty-state icon="bank" title="Aucun rapprochement effectué"
                    description="Importez un relevé bancaire pour lancer le rapprochement automatique des paiements." />
            @endif
        </x-card>
    </div>
</div>
