{{--
    <x-alert> — Bandeau d'information contextuel.
    Props : variant (success|warning|danger|info), title (optionnel), dismissible
    Usage : <x-alert variant="danger" title="Erreur">Le formulaire comporte des erreurs.</x-alert>
--}}
@props([
    'variant' => 'info',
    'title' => null,
    'dismissible' => false,
])

@php
    $variants = [
        'success' => ['bg-success-50 border-success-200 text-success-700', 'check-circle', 'text-success-600'],
        'warning' => ['bg-warning-50 border-warning-200 text-warning-700', 'exclamation', 'text-warning-600'],
        'danger' => ['bg-danger-50 border-danger-200 text-danger-700', 'x-circle', 'text-danger-600'],
        'info' => ['bg-info-50 border-info-100 text-info-700', 'info', 'text-info-600'],
    ];
    [$box, $icon, $iconColor] = $variants[$variant] ?? $variants['info'];
@endphp

<div {{ $attributes->merge(['class' => "flex items-start gap-3 rounded-lg border px-4 py-3 text-sm $box"]) }}
     role="{{ $variant === 'danger' ? 'alert' : 'status' }}"
     @if ($dismissible) x-data="{ show: true }" x-show="show" @endif>
    <x-icon :name="$icon" class="mt-0.5 h-5 w-5 shrink-0 {{ $iconColor }}" />
    <div class="flex-1">
        @if ($title)<p class="font-semibold">{{ $title }}</p>@endif
        <div @class(['mt-0.5' => $title])>{{ $slot }}</div>
    </div>
    @if ($dismissible)
        <button type="button" @click="show = false" class="focus-ring -m-1 rounded p-1 opacity-70 hover:opacity-100" aria-label="Fermer">
            <x-icon name="x" class="h-4 w-4" />
        </button>
    @endif
</div>
