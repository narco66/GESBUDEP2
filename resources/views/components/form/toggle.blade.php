{{--
    <x-form.toggle> — Interrupteur (switch) accessible.
    Props : label (à droite), name, description
    Usage : <x-form.toggle label="Définir comme exercice courant" name="is_current" wire:model="is_current" />
--}}
@props(['label' => null, 'name' => null, 'description' => null])

<label class="flex cursor-pointer items-start gap-3">
    <span class="relative mt-0.5 inline-flex h-6 w-11 shrink-0">
        <input type="checkbox" role="switch" @if ($name) id="{{ $name }}" @endif class="peer sr-only" {{ $attributes }} />
        {{-- Piste --}}
        <span class="absolute inset-0 rounded-full bg-border-strong transition peer-checked:bg-primary-600 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-500"></span>
        {{-- Bouton --}}
        <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
    </span>
    @if ($label)
        <span class="text-sm">
            <span class="font-medium text-ink">{{ $label }}</span>
            @if ($description)<span class="block text-xs text-muted">{{ $description }}</span>@endif
        </span>
    @endif
</label>
