@php
    $levelTypes = $levelTypes ?? [
        1 => ['label' => 'Titre', 'variant' => 'primary'],
        2 => ['label' => 'Article', 'variant' => 'success'],
        3 => ['label' => 'Paragraphe', 'variant' => 'violet'],
        4 => ['label' => 'Rubrique', 'variant' => 'amber'],
    ];
    $type = $levelTypes[$item->level_no] ?? null;
    $hasChildren = $item->children->isNotEmpty();
    $isSelected = $selectedId === $item->id;
    $indent = 12 + $depth * 20;
@endphp

<div wire:key="nom-{{ $item->id }}" x-data="{ open: true }">
    <div
        class="group flex items-center gap-2 border-b border-border/60 py-2 pr-3 transition-colors {{ $isSelected ? 'bg-primary-50' : 'hover:bg-canvas-subtle' }}"
        style="padding-left: {{ $indent }}px"
    >
        {{-- Chevron d'expansion --}}
        @if ($hasChildren)
            <button
                type="button"
                x-on:click="open = !open"
                class="focus-ring flex h-5 w-5 shrink-0 items-center justify-center rounded text-muted-soft hover:text-ink"
                :aria-expanded="open"
                aria-label="Déplier ou replier"
            >
                <x-icon name="chevron-right" class="h-4 w-4 transition-transform" x-bind:class="open ? 'rotate-90' : ''" />
            </button>
        @else
            <span class="h-5 w-5 shrink-0" aria-hidden="true"></span>
        @endif

        {{-- Libellé cliquable (sélection) --}}
        <button
            type="button"
            wire:click="select('{{ $item->id }}')"
            class="focus-ring flex min-w-0 flex-1 items-center gap-2 rounded py-0.5 text-left"
        >
            <span class="shrink-0 font-semibold {{ $isSelected ? 'text-primary-700' : 'text-ink' }}">{{ $item->account_code ?? $item->code }}</span>
            <span class="truncate text-sm {{ $isSelected ? 'text-primary-700' : 'text-ink-soft' }}">{{ $item->label }}</span>
            @if ($type)
                <x-badge :variant="$type['variant']" size="sm" class="hidden shrink-0 sm:inline-flex">{{ $type['label'] }}</x-badge>
            @endif
        </button>

        {{-- Actions --}}
        <div class="flex shrink-0 items-center gap-1">
            <button
                type="button"
                wire:click="select('{{ $item->id }}')"
                class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700"
                aria-label="Voir le détail"
            >
                <x-icon name="eye" class="h-4 w-4" />
            </button>
            @can('nomenclature.manage')
                <button
                    type="button"
                    wire:click="openEdit('{{ $item->id }}')"
                    class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700"
                    aria-label="Modifier"
                >
                    <x-icon name="pencil" class="h-4 w-4" />
                </button>
                @if ($item->level_no < 4)
                    <button
                        type="button"
                        wire:click="openCreate('{{ $item->id }}')"
                        class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700"
                        aria-label="Ajouter un enfant"
                    >
                        <x-icon name="plus" class="h-4 w-4" />
                    </button>
                @endif
            @endcan
        </div>
    </div>

    @if ($hasChildren)
        <div x-show="open" x-collapse>
            @foreach ($item->children as $child)
                @include('livewire.referentiels.partials.nomenclature-tree', ['item' => $child, 'depth' => $depth + 1, 'levelTypes' => $levelTypes])
            @endforeach
        </div>
    @endif
</div>
