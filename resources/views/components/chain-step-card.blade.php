{{--
    <x-chain-step-card> — Carte d'étape numérotée de la chaîne de la dépense
    (vue d'ensemble : 01 → 02 → …). Reliée visuellement par une flèche via `arrow`.
    Props : number (01…), label, value, sub, color, icon, arrow (affiche la flèche à droite)
    Usage : <x-chain-step-card number="02" label="Engagements" value="72" color="violet" icon="briefcase" arrow />
--}}
@props(['number', 'label', 'value' => null, 'sub' => null, 'color' => 'primary', 'icon' => 'flow', 'arrow' => false])

@php
    $tone = [
        'primary' => ['bg-primary-100 text-primary-700', 'text-primary-700'],
        'success' => ['bg-success-100 text-success-700', 'text-success-700'],
        'warning' => ['bg-warning-100 text-warning-700', 'text-warning-700'],
        'danger' => ['bg-danger-100 text-danger-700', 'text-danger-700'],
        'violet' => ['bg-violet-100 text-violet-700', 'text-violet-700'],
        'teal' => ['bg-teal-100 text-teal-700', 'text-teal-700'],
    ][$color] ?? ['bg-primary-100 text-primary-700', 'text-primary-700'];
    [$iconTone, $numTone] = $tone;
@endphp

<div class="relative flex items-center">
    <div {{ $attributes->merge(['class' => 'flex flex-1 items-center gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm']) }}>
        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg {{ $iconTone }}">
            <x-icon :name="$icon" solid class="h-5 w-5" />
        </div>
        <div class="min-w-0">
            <p class="text-xs font-bold {{ $numTone }}">{{ $number }}</p>
            <p class="truncate text-sm font-semibold text-ink">{{ $label }}</p>
            @if ($value !== null)<p class="text-lg font-extrabold tabular text-ink">{{ $value }}</p>@endif
            @if ($sub)<p class="truncate text-xs text-muted">{{ $sub }}</p>@endif
        </div>
    </div>
    @if ($arrow)
        <x-icon name="chevron-right" class="mx-1 hidden h-5 w-5 shrink-0 text-border-strong xl:block" />
    @endif
</div>
