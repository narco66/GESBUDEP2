{{--
    <x-card> — Surface blanche standard.
    Props :
      title   : titre de section (uppercase, style « report-section » si `accent`)
      accent  : ajoute un filet coloré à gauche du titre
      padding : true|false (désactiver pour tableaux pleine largeur)
    Slots : $actions (à droite du titre), défaut (contenu), $footer
    Usage :
      <x-card title="Informations générales">…</x-card>
--}}
@props([
    'title' => null,
    'accent' => false,
    'padding' => true,
])

<div {{ $attributes->merge(['class' => 'rounded-xl border border-border bg-surface shadow-sm']) }}>
    @if ($title || isset($actions))
        <div class="flex items-center justify-between gap-3 border-b border-border px-5 py-3.5">
            @if ($title)
                <h2 class="flex items-center gap-2 text-[13px] font-semibold uppercase tracking-wide text-primary-900">
                    @if ($accent)<span class="h-4 w-1 rounded-full bg-primary-700"></span>@endif
                    {{ $title }}
                </h2>
            @else
                <span></span>
            @endif
            @isset($actions)<div class="flex items-center gap-2">{{ $actions }}</div>@endisset
        </div>
    @endif

    <div class="{{ $padding ? 'p-5' : '' }}">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="border-t border-border px-5 py-3.5">{{ $footer }}</div>
    @endisset
</div>
