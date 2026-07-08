{{--
    <x-form.radio-group> — Groupe de boutons radio (disposition en ligne de « segments »).
    Props : label, name, required, help, options (['value' => 'Libellé']), inline
    Usage :
      <x-form.radio-group label="Type d'engagement" name="type" wire:model="type"
        :options="['administratif'=>'Administratif','juridique'=>'Juridique','comptable'=>'Comptable']" />
--}}
@props(['label' => null, 'name' => null, 'required' => false, 'help' => null, 'options' => [], 'inline' => true])

<x-form.field :label="$label" :name="$name" :required="$required" :help="$help">
    <div role="radiogroup" @if ($label) aria-label="{{ $label }}" @endif
         class="flex {{ $inline ? 'flex-wrap gap-2' : 'flex-col gap-2' }}">
        @foreach ($options as $value => $text)
            <label class="focus-within:ring-2 focus-within:ring-primary-200 inline-flex cursor-pointer items-center gap-2 rounded-lg border border-border-strong px-3 py-2 text-sm text-ink transition has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50 has-[:checked]:text-primary-700">
                <input type="radio" value="{{ $value }}" class="h-4 w-4 accent-primary-600"
                    @if ($name && $errors->has($name)) aria-invalid="true" @endif {{ $attributes }} />
                <span class="font-medium">{{ $text }}</span>
            </label>
        @endforeach
    </div>
</x-form.field>
