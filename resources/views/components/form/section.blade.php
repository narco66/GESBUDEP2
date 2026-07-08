{{--
    <x-form.section> — Sous-section de formulaire : titre + grille de champs.
    Props : title, description, cols (nombre de colonnes de la grille : 1|2|3)
    Usage :
      <x-form.section title="Informations générales" :cols="2">
        <x-form.input … />
        <x-form.input … />
      </x-form.section>
--}}
@props(['title' => null, 'description' => null, 'cols' => 2])

@php
    $grid = [1 => 'sm:grid-cols-1', 2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3'][$cols] ?? 'sm:grid-cols-2';
@endphp

<div {{ $attributes->merge(['class' => 'space-y-4']) }}>
    @if ($title)
        <div>
            <h3 class="text-[13px] font-semibold uppercase tracking-wide text-primary-900">{{ $title }}</h3>
            @if ($description)<p class="mt-0.5 text-xs text-muted">{{ $description }}</p>@endif
        </div>
    @endif
    <div class="grid grid-cols-1 gap-4 {{ $grid }}">
        {{ $slot }}
    </div>
</div>
