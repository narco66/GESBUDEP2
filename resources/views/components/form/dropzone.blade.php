{{--
    <x-form.dropzone> — Zone de dépôt de fichiers (glisser-déposer + parcourir).
    S'appuie sur un <input type="file"> (Livewire wire:model pour l'upload).
    Props : name, label, multiple, accept, hint (formats acceptés)
    Slot : $slot pour la liste/tableau des fichiers déjà ajoutés (ou <x-empty-state>).
    Usage :
      <x-form.dropzone name="documents" label="Documents de référence" multiple
        hint="Formats acceptés : PDF, Word, Excel (max. 10 Mo)" wire:model="documents">
        …tableau fichiers…
      </x-form.dropzone>
--}}
@props(['name' => null, 'label' => null, 'multiple' => false, 'accept' => null, 'hint' => 'Formats acceptés : PDF, Word, Excel (max. 10 Mo)'])

<div class="flex flex-col gap-2">
    @if ($label)<p class="text-[13px] font-medium text-muted">{{ $label }}</p>@endif

    <label class="focus-within:ring-3 focus-within:ring-primary-100 flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-border-strong bg-canvas-subtle px-6 py-8 text-center transition hover:border-primary-400 hover:bg-primary-50/40">
        <x-icon name="upload" class="mb-2 h-8 w-8 text-muted-soft" />
        <p class="text-sm text-ink">
            Glissez-déposez vos fichiers ici
            <span class="font-medium text-primary-700">ou cliquez pour parcourir</span>
        </p>
        @if ($hint)<p class="mt-1 text-xs text-muted-soft">{{ $hint }}</p>@endif
        <input type="file" class="sr-only" @if ($multiple) multiple @endif @if ($accept) accept="{{ $accept }}" @endif {{ $attributes }} />
    </label>

    @if ($name)
        @error($name)<p class="text-xs text-danger-600">{{ $message }}</p>@enderror
        @error($name.'.*')<p class="text-xs text-danger-600">{{ $message }}</p>@enderror
    @endif

    @if (trim($slot) !== '')
        <div class="mt-1">{{ $slot }}</div>
    @endif
</div>
