{{--
    <x-form.date> — Sélecteur de date (natif, avec icône calendrier).
    Props : label, name, required, help
    Usage : <x-form.date label="Date d'engagement" name="date" required wire:model="date" />
--}}
@props(['label' => null, 'name' => null, 'required' => false, 'help' => null])

<x-form.field :label="$label" :name="$name" :required="$required" :help="$help">
    <div class="relative">
        <input type="date" @if ($name) id="{{ $name }}" @endif
            @if ($name && $errors->has($name)) aria-invalid="true" @endif
            {{ $attributes->merge(['class' => 'gb-input pr-9']) }} />
        <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2.5 text-muted-soft">
            <x-icon name="calendar" class="h-4 w-4" />
        </span>
    </div>
</x-form.field>
