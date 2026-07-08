{{--
    <x-tabs> / <x-tab> — Barre d'onglets accessible.
    Usage :
      <x-tabs>
        <x-tab :active="$tab==='infos'" wire:click="$set('tab','infos')">Informations</x-tab>
        <x-tab :active="$tab==='lignes'" :count="6" wire:click="$set('tab','lignes')">Lignes</x-tab>
      </x-tabs>
    Les panneaux sont gérés par la vue appelante (Livewire/Alpine).
--}}
@props([])

<div role="tablist" {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-1 overflow-x-auto border-b border-border']) }}>
    {{ $slot }}
</div>
