{{--
    <x-toolbar> — Barre d'outils de liste : recherche à gauche, filtres/actions à droite.
    Slots : $slot (zone recherche, à gauche) · $filters (à droite)
    Usage :
      <x-toolbar>
        <x-form.search wire:model.live="search" placeholder="Rechercher un exercice…" />
        <x-slot:filters>
          <x-form.select …>…</x-form.select>
          <x-button variant="ghost" icon="refresh">Réinitialiser</x-button>
        </x-slot:filters>
      </x-toolbar>
--}}
<div {{ $attributes->merge(['class' => 'flex flex-col gap-3 border-b border-border p-4 lg:flex-row lg:items-center lg:justify-between']) }}>
    <div class="flex flex-1 items-center gap-2 lg:max-w-md">{{ $slot }}</div>
    @isset($filters)
        <div class="flex flex-wrap items-center gap-2">{{ $filters }}</div>
    @endisset
</div>
