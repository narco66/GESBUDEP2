{{--
    <x-form.input> — Champ texte (avec label/erreur via x-form.field).
    Props : label, name, required, help, type, icon (icône décorative à gauche)
    Le wire:model et autres attributs se passent normalement.
    Usage : <x-form.input label="Code" name="code" required wire:model="code" />
--}}
@props(['label' => null, 'name' => null, 'required' => false, 'help' => null, 'type' => 'text', 'icon' => null])

<x-form.field :label="$label" :name="$name" :required="$required" :help="$help">
    <div class="relative">
        @if ($icon)
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-muted-soft">
                <x-icon :name="$icon" class="h-4 w-4" />
            </span>
        @endif
        <input type="{{ $type }}" @if ($name) id="{{ $name }}" @endif
            @if ($name && $errors->has($name)) aria-invalid="true" @endif
            {{ $attributes->merge(['class' => 'gb-input' . ($icon ? ' pl-9' : '')]) }} />
    </div>
</x-form.field>
