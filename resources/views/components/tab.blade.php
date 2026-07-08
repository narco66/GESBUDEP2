{{--
    <x-tab> — Onglet individuel (à placer dans <x-tabs>).
    Props : active (bool), count (badge numérique optionnel), icon
--}}
@props(['active' => false, 'count' => null, 'icon' => null])

<button type="button" role="tab" @if ($active) aria-selected="true" @else aria-selected="false" @endif
    {{ $attributes->merge(['class' => 'focus-ring -mb-px inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition '
        . ($active ? 'border-primary-700 text-primary-700' : 'border-transparent text-muted hover:border-border-strong hover:text-ink')]) }}>
    @if ($icon)<x-icon :name="$icon" class="h-4 w-4" />@endif
    <span>{{ $slot }}</span>
    @if ($count !== null)
        <span class="rounded-full px-1.5 py-0.5 text-[11px] font-semibold {{ $active ? 'bg-primary-100 text-primary-700' : 'bg-canvas text-muted' }}">{{ $count }}</span>
    @endif
</button>
