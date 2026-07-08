<x-card title="Pièces jointes">
    @if (session('doc_success'))
        <div class="mb-4">
            <x-alert variant="success" dismissible>{{ session('doc_success') }}</x-alert>
        </div>
    @endif

    @can('documents.upload')
        <div class="mb-5 flex flex-col gap-3">
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.input label="Titre (facultatif)" name="uploadTitle" wire:model="uploadTitle"
                              placeholder="Appliqué si un seul fichier ; sinon le nom du fichier est utilisé" />
                <x-form.select label="Type de document" name="uploadTypeCode" wire:model="uploadTypeCode" placeholder="— Type —">
                    @foreach ($documentTypes as $type)
                        <option value="{{ $type->code }}">{{ $type->label }}</option>
                    @endforeach
                </x-form.select>
            </div>

            <x-form.dropzone name="uploadFiles" label="Fichiers" multiple wire:model="uploadFiles"
                             hint="Plusieurs fichiers possibles (10 Mo chacun). Formats : {{ implode(', ', \App\Services\Ged\DocumentService::ALLOWED_EXTENSIONS) }}.">
                @if (is_array($uploadFiles) && count($uploadFiles) > 0)
                    <div class="space-y-1.5">
                        @foreach ($uploadFiles as $i => $f)
                            <div class="flex items-center gap-3 rounded-lg border border-border bg-canvas-subtle px-3 py-2" wire:key="upl-{{ $i }}">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary-700">
                                    <x-icon name="document" class="h-4 w-4" />
                                </span>
                                <p class="min-w-0 flex-1 truncate text-sm font-medium text-ink">{{ $f->getClientOriginalName() }}</p>
                                <span class="shrink-0 text-xs text-muted-soft">{{ \App\Support\Format::fileSize($f->getSize()) }}</span>
                                <button type="button" wire:click="removeUploadFile({{ $i }})" class="focus-ring shrink-0 rounded p-1 text-danger-600 hover:bg-danger-50" aria-label="Retirer">
                                    <x-icon name="x-circle" class="h-4 w-4" />
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-form.dropzone>
            @error('uploadFiles') <p class="text-xs text-danger-600">{{ $message }}</p> @enderror

            <div class="flex items-center justify-between">
                <p class="text-xs text-muted-soft">
                    <x-icon name="information-circle" class="mr-1 inline h-3.5 w-3.5" />
                    Les pièces sont enregistrées automatiquement dès leur dépôt.
                </p>
                <p class="text-xs text-primary-700" wire:loading wire:target="uploadFiles, upload">Enregistrement en cours…</p>
            </div>
        </div>
    @endcan

    <ul class="divide-y divide-border">
        @forelse ($documents as $doc)
            <li class="py-3" wire:key="doc-{{ $doc->id }}">
                <div class="flex items-center gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-danger-50 text-danger-600">
                        <x-icon name="document" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-ink">{{ $doc->title }}</p>
                        <p class="truncate text-xs text-muted">
                            {{ $doc->documentType?->label ?? 'Sans type' }}
                            <span class="text-muted-soft">·</span> v{{ $doc->current_version_no }}
                            <span class="text-muted-soft">·</span> {{ $doc->latestVersion()?->original_name }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <a href="{{ route('documents.download', $doc) }}"
                           class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700"
                           aria-label="Télécharger la dernière version">
                            <x-icon name="download" class="h-4 w-4" />
                        </a>
                        @can('documents.upload')
                            <x-button size="sm" variant="ghost" wire:click="startVersion('{{ $doc->id }}')">Nouvelle version</x-button>
                        @endcan
                    </div>
                </div>

                {{-- Formulaire de nouvelle version (versionnage immuable). --}}
                @if ($versionTargetId === $doc->id)
                    <div class="mt-3 rounded-lg border border-border bg-canvas-subtle p-3">
                        <x-form.dropzone name="versionFile" label="Nouveau fichier (nouvelle version)" wire:model="versionFile"
                                         hint="Un fichier, 10 Mo maximum. Formats : {{ implode(', ', \App\Services\Ged\DocumentService::ALLOWED_EXTENSIONS) }}." />
                        <div class="mt-2 flex items-center justify-end gap-2">
                            <x-button size="sm" variant="secondary" wire:click="cancelVersion">Annuler</x-button>
                            <x-button size="sm" variant="primary" icon="upload" wire:click="uploadNewVersion"
                                      wire:loading.attr="disabled" wire:target="uploadNewVersion, versionFile">
                                <span wire:loading.remove wire:target="uploadNewVersion">Enregistrer la version</span>
                                <span wire:loading wire:target="uploadNewVersion">Envoi…</span>
                            </x-button>
                        </div>
                    </div>
                @endif

                {{-- Historique des versions (immuable, du plus récent au plus ancien). --}}
                @if ($doc->versions->count() > 1)
                    <details class="mt-2">
                        <summary class="cursor-pointer text-xs font-medium text-primary-700 hover:underline">
                            Historique des versions ({{ $doc->versions->count() }})
                        </summary>
                        <ul class="mt-2 space-y-1.5 border-l-2 border-border pl-3">
                            @foreach ($doc->versions as $v)
                                <li class="flex items-center gap-2 text-xs text-muted">
                                    <a href="{{ route('documents.download', ['document' => $doc->id, 'version' => $v->version_no]) }}"
                                       class="font-medium text-primary-700 hover:underline">v{{ $v->version_no }}</a>
                                    <span class="truncate text-ink-soft">{{ $v->original_name }}</span>
                                    <span class="text-muted-soft">·</span> {{ \App\Support\Format::fileSize($v->size_bytes) }}
                                    <span class="text-muted-soft">·</span> {{ $v->uploader?->display_name ?? '—' }}
                                    <span class="text-muted-soft">·</span> @dateFr($v->uploaded_at)
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </li>
        @empty
            <li>
                <x-empty-state icon="document" title="Aucune pièce jointe" description="Aucun document n'est encore associé à cet élément." />
            </li>
        @endforelse
    </ul>
</x-card>
