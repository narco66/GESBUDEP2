{{--
    <x-progress> — Barre de progression (taux d'exécution) avec valeur optionnelle.
    Props : value (0..100), color, showValue (affiche « xx,x % » à droite), size (sm|md)
    Usage : <x-progress :value="40.54" color="success" showValue />
--}}
@props(['value' => 0, 'color' => 'success', 'showValue' => false, 'size' => 'md'])

@php
    $v = max(0, min(100, (float) $value));
    $bar = [
        'primary' => 'bg-primary-600', 'success' => 'bg-success-600', 'warning' => 'bg-warning-500',
        'danger' => 'bg-danger-600', 'violet' => 'bg-violet-600', 'teal' => 'bg-teal-600',
    ][$color] ?? 'bg-success-600';
    $h = $size === 'sm' ? 'h-1.5' : 'h-2';
@endphp

<div {{ $attributes->merge(['class' => 'flex items-center gap-2']) }}>
    <div class="{{ $h }} flex-1 overflow-hidden rounded-full bg-canvas" role="progressbar"
         aria-valuenow="{{ (int) $v }}" aria-valuemin="0" aria-valuemax="100">
        <div class="h-full rounded-full {{ $bar }}" style="width: {{ $v }}%"></div>
    </div>
    @if ($showValue)
        <span class="shrink-0 text-xs font-medium tabular text-muted">{{ \App\Support\Format::percent($v, 2) }}</span>
    @endif
</div>
