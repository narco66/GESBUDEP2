{{--
    <x-badge> — Pilule d'état générique.
    Props : variant (neutral|primary|success|warning|amber|danger|info|violet|teal),
            size (sm|md), dot (affiche une pastille)
    Usage : <x-badge variant="success">Validé</x-badge>
--}}
@props([
    'variant' => 'neutral',
    'size' => 'md',
    'dot' => false,
])

@php
    $variants = [
        'neutral' => 'bg-canvas text-muted',
        'primary' => 'bg-primary-100 text-primary-800',
        'success' => 'bg-success-100 text-success-700',
        'warning' => 'bg-warning-100 text-warning-700',
        'amber' => 'bg-amber-100 text-amber-700',
        'danger' => 'bg-danger-100 text-danger-700',
        'info' => 'bg-info-100 text-info-700',
        'violet' => 'bg-violet-100 text-violet-700',
        'teal' => 'bg-teal-100 text-teal-700',
    ];
    $dotColors = [
        'neutral' => 'bg-muted-soft', 'primary' => 'bg-primary-600', 'success' => 'bg-success-600',
        'warning' => 'bg-warning-500', 'amber' => 'bg-amber-500', 'danger' => 'bg-danger-600',
        'info' => 'bg-info-600', 'violet' => 'bg-violet-600', 'teal' => 'bg-teal-600',
    ];
    $sizes = ['sm' => 'px-2 py-0.5 text-[11px]', 'md' => 'px-2.5 py-0.5 text-xs'];
    $classes = "inline-flex items-center gap-1.5 rounded-full font-medium {$sizes[$size]} {$variants[$variant]}";
@endphp

<span {{ $attributes->merge(['class' => $classes]) }}>
    @if ($dot)<span class="h-1.5 w-1.5 rounded-full {{ $dotColors[$variant] }}"></span>@endif
    {{ $slot }}
</span>
