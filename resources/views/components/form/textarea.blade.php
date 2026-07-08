{{--
    <x-form.textarea> — Zone de texte avec compteur de caractères optionnel.
    Props : label, name, required, help, rows, maxlength (affiche le compteur)
    Usage : <x-form.textarea label="Description" name="desc" :maxlength="500" wire:model="desc" rows="4" />
--}}
@props(['label' => null, 'name' => null, 'required' => false, 'help' => null, 'rows' => 3, 'maxlength' => null])

<x-form.field :label="$label" :name="$name" :required="$required" :help="$help">
    <div @if ($maxlength) x-data="{ len: ($el.querySelector('textarea')?.value.length) || 0 }" @endif class="relative">
        <textarea @if ($name) id="{{ $name }}" @endif rows="{{ $rows }}"
            @if ($maxlength) maxlength="{{ $maxlength }}" x-on:input="len = $event.target.value.length" @endif
            @if ($name && $errors->has($name)) aria-invalid="true" @endif
            {{ $attributes->merge(['class' => 'gb-input resize-y' . ($maxlength ? ' pb-6' : '')]) }}></textarea>
        @if ($maxlength)
            <span class="pointer-events-none absolute bottom-2 right-3 text-[11px] text-muted-soft">
                <span x-text="len">0</span> / {{ $maxlength }}
            </span>
        @endif
    </div>
</x-form.field>
