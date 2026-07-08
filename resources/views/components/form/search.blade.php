{{--
    <x-form.search> — Champ de recherche compact (icône loupe), sans label.
    Usage : <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher…" />
--}}
@props(['placeholder' => 'Rechercher…'])

<div class="relative w-full">
    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-muted-soft">
        <x-icon name="search" class="h-4 w-4" />
    </span>
    <input type="search" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}"
        {{ $attributes->merge(['class' => 'gb-input pl-9']) }} />
</div>
