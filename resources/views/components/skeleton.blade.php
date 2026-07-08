{{--
    <x-skeleton> — Placeholder de chargement.
    Props : type (line|title|card|table), lines (nombre de lignes pour type=line/table)
    Usage : <x-skeleton type="table" :lines="5" />  ·  <div wire:loading><x-skeleton type="card" /></div>
--}}
@props(['type' => 'line', 'lines' => 3])

@php $bar = 'animate-pulse rounded bg-canvas'; @endphp

@if ($type === 'card')
    <div {{ $attributes->merge(['class' => 'rounded-xl border border-border bg-surface p-5 shadow-sm']) }}>
        <div class="{{ $bar }} h-4 w-1/3"></div>
        <div class="{{ $bar }} mt-4 h-8 w-2/3"></div>
        <div class="{{ $bar }} mt-3 h-3 w-1/2"></div>
    </div>
@elseif ($type === 'table')
    <div {{ $attributes->merge(['class' => 'space-y-3']) }}>
        @for ($i = 0; $i < $lines; $i++)
            <div class="flex items-center gap-4">
                <div class="{{ $bar }} h-4 w-16"></div>
                <div class="{{ $bar }} h-4 flex-1"></div>
                <div class="{{ $bar }} h-4 w-24"></div>
                <div class="{{ $bar }} h-4 w-20"></div>
            </div>
        @endfor
    </div>
@elseif ($type === 'title')
    <div {{ $attributes->merge(['class' => "$bar h-6 w-48"]) }}></div>
@else
    <div {{ $attributes->merge(['class' => 'space-y-2']) }}>
        @for ($i = 0; $i < $lines; $i++)
            <div class="{{ $bar }} h-4" style="width: {{ [100, 90, 75, 85, 60][$i % 5] }}%"></div>
        @endfor
    </div>
@endif
