{{--
    <x-button> — Bouton / lien d'action.
    Props :
      variant : primary | secondary | ghost | danger | danger-outline | success | navy
      size    : sm | md | lg
      icon        : nom d'icône (x-icon) placée à gauche
      icon-trailing : nom d'icône placée à droite
      href    : rend un <a> au lieu d'un <button>
      loading : affiche un spinner (utile avec wire:loading)
      type    : type du bouton (button par défaut)
    Usage : <x-button variant="primary" icon="plus">Nouvel engagement</x-button>
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'icon' => null,
    'iconTrailing' => null,
    'href' => null,
    'loading' => false,
    'type' => 'button',
])

@php
    $variants = [
        'primary' => 'bg-primary-700 text-white hover:bg-primary-800 border border-transparent shadow-sm',
        'secondary' => 'bg-surface text-ink border border-border-strong hover:bg-canvas',
        'ghost' => 'bg-transparent text-muted border border-transparent hover:bg-canvas hover:text-ink',
        'danger' => 'bg-danger-600 text-white hover:bg-danger-700 border border-transparent shadow-sm',
        'danger-outline' => 'bg-surface text-danger-700 border border-danger-200 hover:bg-danger-50',
        'success' => 'bg-success-600 text-white hover:bg-success-700 border border-transparent shadow-sm',
        'navy' => 'bg-navy text-white hover:bg-navy-800 border border-transparent shadow-sm',
    ];
    $sizes = [
        'sm' => 'h-8 px-3 text-xs gap-1.5',
        'md' => 'h-10 px-4 text-sm gap-2',
        'lg' => 'h-11 px-5 text-sm gap-2',
    ];
    $iconSize = $size === 'sm' ? 'h-4 w-4' : 'h-5 w-5';
    $base = 'focus-ring inline-flex items-center justify-center rounded-lg font-medium transition disabled:cursor-not-allowed disabled:opacity-60';
    $classes = trim("$base {$sizes[$size]} {$variants[$variant]}");
@endphp

@php $tag = $href ? 'a' : 'button'; @endphp
<{{ $tag }}
    @if ($href) href="{{ $href }}" @else type="{{ $type }}" @endif
    {{ $attributes->merge(['class' => $classes]) }}
>
    @if ($loading)
        <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
        </svg>
    @elseif ($icon)
        <x-icon :name="$icon" class="{{ $iconSize }} shrink-0" />
    @endif
    <span>{{ $slot }}</span>
    @if ($iconTrailing)
        <x-icon :name="$iconTrailing" class="{{ $iconSize }} shrink-0" />
    @endif
</{{ $tag }}>
