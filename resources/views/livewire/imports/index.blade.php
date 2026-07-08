<div>
    <x-page-header
        title="Importation des données"
        description="Point d'entrée unique : référentiel institutionnel, nomenclature budgétaire, Plan Annuel de Performance et Budget — avec contrôle, traçabilité et rapport."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Importation']]"
    />

    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Importation terminée">{{ session('success') }}</x-info-box>
        </div>
    @endif

    @if (session('error'))
        <div class="mb-4">
            <x-alert variant="danger" title="Échec de l'importation">{{ session('error') }}</x-alert>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Assistant d'import --}}
        <x-card title="Nouvel import" accent>
            <form wire:submit="import" class="space-y-5">
                <x-form.select label="Type de données à importer" name="importType" required wire:model.live="importType">
                    @foreach ($importGroups as $group => $options)
                        <optgroup label="{{ $group }}">
                            @foreach ($options as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </x-form.select>

                @if ($currentMeta)
                    <p class="-mt-2 text-xs text-muted">{{ $currentMeta['hint'] }}</p>
                @endif

                <x-form.dropzone name="uploadFile" label="Fichier à importer" wire:model="uploadFile"
                    accept=".csv,.txt,.json" hint="Formats acceptés : CSV, TXT, JSON (max. 10 Mo)">
                    <div wire:loading wire:target="uploadFile" class="flex items-center gap-2 rounded-lg border border-border bg-canvas-subtle px-3 py-2 text-sm text-muted">
                        <x-icon name="refresh" class="h-4 w-4 animate-spin" />
                        Chargement du fichier…
                    </div>
                    @if ($uploadFile)
                        <div wire:loading.remove wire:target="uploadFile" class="flex items-center gap-3 rounded-lg border border-border bg-surface px-3 py-2.5">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary-700">
                                <x-icon name="document" class="h-5 w-5" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-ink">{{ $uploadFile->getClientOriginalName() }}</p>
                                <p class="text-xs text-muted">Prêt à être importé</p>
                            </div>
                            <x-badge variant="success" dot>Chargé</x-badge>
                        </div>
                    @endif
                </x-form.dropzone>

                <div class="flex flex-wrap items-center gap-2">
                    <x-button type="submit" icon="upload" wire:loading.attr="disabled" wire:target="import">
                        <span wire:loading.remove wire:target="import">Lancer l'import</span>
                        <span wire:loading wire:target="import">Import en cours…</span>
                    </x-button>
                    <x-button type="button" variant="secondary" icon="download" wire:click="downloadTemplate">
                        Télécharger le modèle
                    </x-button>
                </div>
            </form>

            <div class="mt-5">
                <x-info-box title="Format CSV attendu">
                    Séparateur point-virgule (<code>;</code>). La première ligne contient les en-têtes.
                    L'import s'exécute en transaction atomique.
                </x-info-box>
            </div>
        </x-card>

        {{-- Détail de l'import sélectionné --}}
        <x-card title="Détail de l'import sélectionné" accent>
            @if ($selectedJob)
                <dl class="divide-y divide-border">
                    <div class="flex items-center justify-between gap-4 py-2.5">
                        <dt class="text-sm text-muted">Type</dt>
                        <dd class="text-sm font-medium text-ink">{{ $importTypes[$selectedJob->import_type] ?? $selectedJob->import_type }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-2.5">
                        <dt class="text-sm text-muted">Fichier</dt>
                        <dd class="min-w-0 truncate text-sm font-medium text-ink">{{ $selectedJob->original_filename ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-2.5">
                        <dt class="text-sm text-muted">Statut</dt>
                        <dd><x-badge-statut :status="$selectedJob->status === 'completed' ? 'completed' : ($selectedJob->status === 'failed' ? 'failed' : 'pending')" /></dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-2.5">
                        <dt class="text-sm text-muted">Lignes acceptées</dt>
                        <dd class="num text-sm font-medium text-success-700">{{ $selectedJob->accepted_rows }} / {{ $selectedJob->total_rows }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-2.5">
                        <dt class="text-sm text-muted">Lignes rejetées</dt>
                        <dd class="num text-sm font-medium {{ $selectedJob->rejected_rows > 0 ? 'text-danger-600' : 'text-muted' }}">{{ $selectedJob->rejected_rows }}</dd>
                    </div>
                </dl>

                @if ($selectedJob->report_summary)
                    <p class="mt-4 text-sm text-muted">{{ $selectedJob->report_summary }}</p>
                @endif

                @if ($selectedJob->rows->where('status', 'rejected')->isNotEmpty())
                    <div class="mt-4">
                        <p class="mb-2 flex items-center gap-1.5 text-[13px] font-semibold text-danger-700">
                            <x-icon name="x-circle" class="h-4 w-4" />
                            Erreurs détectées
                        </p>
                        <div class="max-h-48 space-y-1 overflow-y-auto rounded-lg border border-border bg-canvas-subtle p-3">
                            @foreach ($selectedJob->rows->where('status', 'rejected') as $row)
                                @foreach ($row->errors as $error)
                                    <p class="text-xs text-ink"><span class="font-medium">Ligne {{ $row->row_no }}</span> : {{ $error->message }}</p>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                @endif
            @else
                <x-empty-state icon="clipboard" title="Aucun import sélectionné"
                    description="Sélectionnez un import dans l'historique ci-dessous pour afficher son rapport détaillé." />
            @endif
        </x-card>
    </div>

    {{-- Historique des importations --}}
    <div class="mt-6">
        <x-card title="Historique des importations" accent :padding="false">
            <div class="overflow-x-auto">
                <table class="gb-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Fichier</th>
                            <th class="num">Résultat</th>
                            <th>Statut</th>
                            <th class="num">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($jobs as $job)
                            <tr wire:key="job-{{ $job->id }}" @class(['bg-primary-50/40' => $selectedJobId === $job->id])>
                                <td class="text-muted">@dateHeureFr($job->created_at)</td>
                                <td class="text-ink">{{ $importTypes[$job->import_type] ?? $job->import_type }}</td>
                                <td class="text-muted">{{ $job->original_filename ?? '—' }}</td>
                                <td class="num">{{ $job->accepted_rows }} / {{ $job->total_rows }}</td>
                                <td><x-badge-statut :status="$job->status === 'completed' ? 'completed' : ($job->status === 'failed' ? 'failed' : 'pending')" /></td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        <button type="button" wire:click="selectJob('{{ $job->id }}')"
                                            class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700" aria-label="Voir le rapport">
                                            <x-icon name="eye" class="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-0!">
                                    <x-empty-state icon="upload" title="Aucun import enregistré"
                                        description="Lancez votre premier import pour alimenter les référentiels institutionnels." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-slot:footer>
                <x-pagination :paginator="$jobs" label="imports" />
            </x-slot:footer>
        </x-card>
    </div>
</div>
