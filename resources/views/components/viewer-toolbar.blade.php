{{--
    <x-viewer-toolbar> — Barre d'outils de visionneuse d'aperçu de rapport.
    Présentational : les actions (pagination/zoom/plein écran) sont câblées par la vue.
    Props : page, pages (pagination), downloadUrl, printUrl
    Slot : $slot pour des actions additionnelles.
    Usage : <x-viewer-toolbar :page="1" :pages="8" :downloadUrl="…" />
--}}
@props(['page' => 1, 'pages' => 1, 'downloadUrl' => null, 'printUrl' => null])

<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-canvas-subtle px-3 py-2']) }}>
    <div class="flex items-center gap-1 text-sm text-muted">
        <button type="button" class="focus-ring rounded p-1.5 hover:bg-surface disabled:opacity-40" aria-label="Page précédente" {{ $page <= 1 ? 'disabled' : '' }}>
            <x-icon name="chevron-left" class="h-4 w-4" />
        </button>
        <span class="px-2 tabular">Page {{ $page }} / {{ $pages }}</span>
        <button type="button" class="focus-ring rounded p-1.5 hover:bg-surface disabled:opacity-40" aria-label="Page suivante" {{ $page >= $pages ? 'disabled' : '' }}>
            <x-icon name="chevron-right" class="h-4 w-4" />
        </button>
    </div>
    <div class="flex items-center gap-1">
        {{ $slot }}
        @if ($printUrl)
            <a href="{{ $printUrl }}" target="_blank" class="focus-ring rounded-lg p-2 text-muted hover:bg-surface hover:text-ink" aria-label="Imprimer">
                <x-icon name="printer" class="h-5 w-5" />
            </a>
        @endif
        @if ($downloadUrl)
            <a href="{{ $downloadUrl }}" class="focus-ring rounded-lg p-2 text-muted hover:bg-surface hover:text-ink" aria-label="Télécharger" download>
                <x-icon name="download" class="h-5 w-5" />
            </a>
        @endif
    </div>
</div>
