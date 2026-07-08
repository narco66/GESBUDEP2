{{--
    <x-page-header> — En-tête de page : fil d'Ariane + titre + description + actions.
    Usage :
      <x-page-header title="Engagements" description="…" :breadcrumbs="[...]">
        <x-slot:actions><x-button>…</x-button></x-slot:actions>
      </x-page-header>
--}}
@props([
    'title',
    'description' => null,
    'breadcrumbs' => [],
])

<div {{ $attributes->merge(['class' => 'mb-6']) }}>
    <x-breadcrumb :items="$breadcrumbs" />
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-ink">{{ $title }}</h1>
            @if ($description)
                <p class="mt-1 text-sm text-muted">{{ $description }}</p>
            @endif
        </div>
        @if (isset($actions))
            <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endif
    </div>
</div>
