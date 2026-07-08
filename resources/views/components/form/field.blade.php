{{--
    <x-form.field> — Enveloppe de champ : label + astérisque requis + aide + message d'erreur.
    Mutualisé par input/select/textarea/date/montant. Peut aussi envelopper un champ custom.
    Props : label, name (pour @error et l'association label/for), required, help, for
    Usage : <x-form.field label="Objet" name="objet" required help="…">…contrôle…</x-form.field>
--}}
@props(['label' => null, 'name' => null, 'required' => false, 'help' => null, 'for' => null])

@php $id = $for ?? $name; @endphp

<div {{ $attributes->merge(['class' => 'flex flex-col gap-1.5']) }}>
    @if ($label)
        <label @if ($id) for="{{ $id }}" @endif class="text-[13px] font-medium text-muted">
            {{ $label }}
            @if ($required)<span class="text-danger-600" aria-hidden="true">*</span><span class="sr-only">(obligatoire)</span>@endif
        </label>
    @endif

    {{ $slot }}

    @if ($help && !($name && $errors->has($name)))
        <p class="text-xs text-muted-soft">{{ $help }}</p>
    @endif
    @if ($name)
        @error($name)
            <p class="flex items-center gap-1 text-xs text-danger-600"><x-icon name="x-circle" class="h-3.5 w-3.5" />{{ $message }}</p>
        @enderror
    @endif
</div>
