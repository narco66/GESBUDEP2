{{--
    <x-kpi-tile> — Tuile « Indicateurs clés » (icône + libellé + valeur), format compact.
    Props : label, value, icon, color (défaut success)
    Usage : <x-kpi-tile label="Total engagé" value="@montant($x)" icon="briefcase" color="primary" />
--}}
@props(['label', 'value', 'icon' => 'chart', 'color' => 'success'])

@php
    $tone = [
        'primary' => 'text-primary-600', 'success' => 'text-success-600', 'warning' => 'text-warning-600',
        'danger' => 'text-danger-600', 'violet' => 'text-violet-600', 'teal' => 'text-teal-600', 'info' => 'text-info-600',
    ][$color] ?? 'text-success-600';
@endphp

<div {{ $attributes->merge(['class' => 'flex items-center gap-3 py-2']) }}>
    <x-icon :name="$icon" class="h-6 w-6 shrink-0 {{ $tone }}" />
    <div class="min-w-0">
        <p class="truncate text-xs text-muted">{{ $label }}</p>
        <p class="text-base font-bold tabular {{ $tone }}">{{ $value }}</p>
    </div>
</div>
