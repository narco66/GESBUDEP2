{{--
    <x-stat-card> — Indicateur de tableau de bord / de liste.
    Props :
      label, value, sub  : libellé, valeur principale, sous-texte
      color   : primary|success|warning|danger|violet|teal|amber|info (alias : blue|green|orange|red|purple)
      icon    : nom d'icône (x-icon)
      variant : circle (grosse pastille ronde — écrans de liste) | square (petit carré — dashboards)
      progress: 0..100 (affiche une barre de progression)
      trend   : texte de tendance (ex : « +12,3 % »), trendUp (bool) pour la couleur
    Usage :
      <x-stat-card label="Total engagé" value="@montant($x)" color="violet" icon="briefcase" />
--}}
@props([
    'label',
    'value',
    'sub' => null,
    'color' => 'primary',
    'icon' => 'chart',
    'variant' => 'circle',
    'progress' => null,
    'trend' => null,
    'trendUp' => true,
])

@php
    $aliases = ['blue' => 'primary', 'green' => 'success', 'orange' => 'warning', 'red' => 'danger', 'purple' => 'violet'];
    $c = $aliases[$color] ?? $color;
    $tone = [
        'primary' => ['bg-primary-100 text-primary-700', 'bg-primary-600'],
        'success' => ['bg-success-100 text-success-700', 'bg-success-600'],
        'warning' => ['bg-warning-100 text-warning-700', 'bg-warning-500'],
        'danger' => ['bg-danger-100 text-danger-700', 'bg-danger-600'],
        'violet' => ['bg-violet-100 text-violet-700', 'bg-violet-600'],
        'teal' => ['bg-teal-100 text-teal-700', 'bg-teal-600'],
        'amber' => ['bg-amber-100 text-amber-700', 'bg-amber-500'],
        'info' => ['bg-info-100 text-info-700', 'bg-info-600'],
    ][$c] ?? ['bg-primary-100 text-primary-700', 'bg-primary-600'];
    [$iconTone, $barTone] = $tone;
    $iconBox = $variant === 'square' ? 'h-9 w-9 rounded-lg' : 'h-12 w-12 rounded-full';
    $iconSize = $variant === 'square' ? 'h-5 w-5' : 'h-6 w-6';
@endphp

<div {{ $attributes->merge(['class' => 'rounded-xl border border-border bg-surface p-4 shadow-sm']) }}>
    <div class="flex items-start gap-3">
        <div class="flex {{ $iconBox }} shrink-0 items-center justify-center {{ $iconTone }}">
            <x-icon :name="$icon" :solid="$variant === 'circle'" class="{{ $iconSize }}" />
        </div>
        <div class="min-w-0 flex-1">
            <p class="truncate text-xs font-medium text-muted">{{ $label }}</p>
            <p class="mt-0.5 text-2xl font-extrabold tabular text-ink">{{ $value }}</p>
            <div class="mt-0.5 flex items-center gap-2">
                @if ($sub)<span class="truncate text-xs text-muted">{{ $sub }}</span>@endif
                @if ($trend)
                    <span class="text-xs font-semibold {{ $trendUp ? 'text-success-600' : 'text-danger-600' }}">{{ $trend }}</span>
                @endif
            </div>
        </div>
    </div>
    @if ($progress !== null)
        <div class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-canvas" role="progressbar" aria-valuenow="{{ (int) $progress }}" aria-valuemin="0" aria-valuemax="100">
            <div class="h-full rounded-full {{ $barTone }}" style="width: {{ max(0, min(100, (float) $progress)) }}%"></div>
        </div>
    @endif
</div>
