{{--
    <x-form.tag-select> — Champ à jetons (chips) : affiche la/les valeur(s) sélectionnée(s)
    avec possibilité de retrait, et un tag de type optionnel.
    Composant présentationnel : le retrait déclenche l'action Livewire passée via `remove`.
    Props : label, name, required, help, items (['label'=>…, 'type'=>…, 'value'=>…]),
            placeholder, remove (nom de méthode Livewire recevant la value)
    Usage :
      <x-form.tag-select label="Tiers / Fournisseur" name="tiers"
        :items="[['label'=>'HP Afrique','type'=>'Fournisseur','value'=>12]]" remove="removeTier" />
--}}
@props(['label' => null, 'name' => null, 'required' => false, 'help' => null, 'items' => [], 'placeholder' => 'Sélectionner…', 'remove' => null])

<x-form.field :label="$label" :name="$name" :required="$required" :help="$help">
    <div class="flex min-h-10 flex-wrap items-center gap-1.5 rounded-lg border border-border-strong bg-surface px-2 py-1.5 focus-within:border-primary-500 focus-within:ring-3 focus-within:ring-primary-100">
        @forelse ($items as $item)
            <span class="inline-flex items-center gap-1.5 rounded-md bg-primary-50 py-1 pl-2 pr-1 text-sm text-primary-700">
                {{ $item['label'] }}
                @if (!empty($item['type']))
                    <x-badge variant="success" size="sm">{{ $item['type'] }}</x-badge>
                @endif
                @if ($remove)
                    <button type="button" wire:click="{{ $remove }}({{ is_numeric($item['value'] ?? null) ? $item['value'] : "'".addslashes($item['value'] ?? '')."'" }})"
                            class="focus-ring rounded p-0.5 text-primary-500 hover:text-danger-600" aria-label="Retirer {{ $item['label'] }}">
                        <x-icon name="x" class="h-3.5 w-3.5" />
                    </button>
                @endif
            </span>
        @empty
            <span class="px-1 text-sm text-muted-soft">{{ $placeholder }}</span>
        @endforelse
        {{ $slot }}
    </div>
</x-form.field>
