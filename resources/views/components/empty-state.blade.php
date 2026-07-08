{{--
    <x-empty-state> — État vide illustré avec appel à l'action optionnel.
    Props : icon (défaut « document »), title, description
    Slot : $slot pour un/des bouton(s) d'action.
    Usage :
      <x-empty-state icon="flow" title="Aucun engagement" description="Créez le premier engagement de l'exercice.">
        <x-button icon="plus">Nouvel engagement</x-button>
      </x-empty-state>
--}}
@props(['icon' => 'document', 'title' => 'Aucune donnée', 'description' => null])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-12 text-center']) }}>
    <div class="mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-canvas text-muted-soft">
        <x-icon :name="$icon" class="h-7 w-7" />
    </div>
    <p class="text-sm font-semibold text-ink">{{ $title }}</p>
    @if ($description)
        <p class="mt-1 max-w-sm text-sm text-muted">{{ $description }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="mt-5 flex items-center gap-2">{{ $slot }}</div>
    @endif
</div>
