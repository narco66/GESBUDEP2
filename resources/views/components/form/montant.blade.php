{{--
    <x-form.montant> — Saisie de montant (aligné à droite, chiffres tabulaires, devise en suffixe).
    Le formatage des milliers à la saisie est géré côté Livewire ; ce composant assure
    la présentation (alignement, devise). Utiliser inputmode décimal.
    Props : label, name, required, help, devise (défaut : config gesbudep.devise)
    Usage : <x-form.montant label="Montant engagé" name="montant" required wire:model="montant" />
--}}
@props(['label' => null, 'name' => null, 'required' => false, 'help' => null, 'devise' => null])

@php $dev = $devise ?? config('gesbudep.devise', 'FCFA'); @endphp

<x-form.field :label="$label" :name="$name" :required="$required" :help="$help">
    <div class="relative">
        <input type="text" inputmode="decimal" @if ($name) id="{{ $name }}" @endif
            @if ($name && $errors->has($name)) aria-invalid="true" @endif
            {{ $attributes->merge(['class' => 'gb-input tabular pr-14 text-right']) }} />
        <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-xs font-medium text-muted">
            {{ $dev }}
        </span>
    </div>
</x-form.field>
