{{--
    <x-attachments> — Liste de pièces jointes (icône type, nom, taille, action).
    Props : files (['name'=>…, 'size'=>…, 'type'=>'PDF', 'url'=>…]), title
    Slot : $slot pour un pied (ex : « Voir tous les documents »).
    Usage :
      <x-attachments title="Documents associés (3)" :files="$documents" />
--}}
@props(['files' => [], 'title' => null])

<div {{ $attributes }}>
    @if ($title)<h3 class="mb-3 text-[13px] font-semibold uppercase tracking-wide text-primary-900">{{ $title }}</h3>@endif
    @if (count($files))
        <ul class="space-y-2">
            @foreach ($files as $file)
                <li class="flex items-center gap-3 rounded-lg border border-border bg-surface px-3 py-2.5">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-danger-50 text-danger-600">
                        <x-icon name="document" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-ink">{{ $file['name'] ?? 'Document' }}</p>
                        <p class="text-xs text-muted">{{ $file['type'] ?? 'PDF' }}@if (!empty($file['size'])) · {{ $file['size'] }}@endif</p>
                    </div>
                    @if (!empty($file['url']))
                        <a href="{{ $file['url'] }}" class="focus-ring rounded-lg p-2 text-muted hover:bg-canvas hover:text-primary-700" aria-label="Télécharger {{ $file['name'] ?? '' }}" download>
                            <x-icon name="download" class="h-5 w-5" />
                        </a>
                    @endif
                </li>
            @endforeach
        </ul>
    @else
        <x-empty-state icon="document" title="Aucun document" description="Aucune pièce jointe pour le moment." />
    @endif
    @if (trim($slot) !== '')<div class="mt-3">{{ $slot }}</div>@endif
</div>
