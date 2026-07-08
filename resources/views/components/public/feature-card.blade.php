{{--
    <x-public.feature-card> — Carte de fonctionnalité (icône + titre + description).
    Props : icon, title, color (royal|bleu|ciel|or|nuit)
--}}
@props(['icon' => 'chart', 'title', 'color' => 'royal'])

@php
    $tone = [
        'royal' => 'bg-ciel-50 text-royal',
        'bleu' => 'bg-ciel-50 text-bleu',
        'ciel' => 'bg-ciel-100 text-royal',
        'or' => 'bg-or-100 text-or',
        'nuit' => 'bg-nuit/5 text-nuit',
    ][$color] ?? 'bg-ciel-50 text-royal';
@endphp

<div {{ $attributes->merge(['class' => 'group rounded-2xl border border-ciel-100 bg-surface p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-ciel hover:shadow-md']) }}>
    <div class="flex h-12 w-12 items-center justify-center rounded-xl {{ $tone }}">
        <x-icon :name="$icon" class="h-6 w-6" />
    </div>
    <h3 class="mt-4 text-lg font-bold text-nuit">{{ $title }}</h3>
    <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $slot }}</p>
</div>
