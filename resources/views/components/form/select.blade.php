{{--
    <x-form.select> — Liste déroulante (chevron custom).
    Props : label, name, required, help, placeholder (option vide optionnelle)
    Slot : les <option>. Usage :
      <x-form.select label="Statut" name="status" wire:model="status">
        <option value="">Tous</option>
        <option value="open">Ouvert</option>
      </x-form.select>
--}}
@props(['label' => null, 'name' => null, 'required' => false, 'help' => null, 'placeholder' => null])

<x-form.field :label="$label" :name="$name" :required="$required" :help="$help">
    <div class="relative">
        <select @if ($name) id="{{ $name }}" @endif
            @if ($name && $errors->has($name)) aria-invalid="true" @endif
            {{ $attributes->merge(['class' => 'gb-input appearance-none pr-9']) }}>
            @if ($placeholder)<option value="">{{ $placeholder }}</option>@endif
            {{ $slot }}
        </select>
        <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2.5 text-muted-soft">
            <x-icon name="chevron-down" class="h-4 w-4" />
        </span>
    </div>
</x-form.field>
