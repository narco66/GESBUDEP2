@php
    $palette = ['primary', 'success', 'violet', 'warning', 'teal'];
    $variant = $palette[((int) ($unit->type?->hierarchy_level ?? 0)) % count($palette)];
    $children = $unit->children;
    $hasChildren = $children->isNotEmpty();
    $isSelected = $selectedId === $unit->id;
@endphp

<div wire:key="org-{{ $unit->id }}" x-data="{ open: true }">
    <div
        class="group flex items-center gap-2 py-2 pr-3 transition-colors hover:bg-canvas {{ $isSelected ? 'bg-primary-50' : '' }}"
        style="padding-left: {{ 12 + ($depth * 20) }}px"
    >
        {{-- Chevron d'expansion --}}
        @if ($hasChildren)
            <button
                type="button"
                @click="open = !open"
                class="focus-ring flex h-5 w-5 shrink-0 items-center justify-center rounded text-muted-soft hover:text-ink"
                :aria-expanded="open ? 'true' : 'false'"
                aria-label="Développer ou réduire"
            >
                <x-icon name="chevron-right" class="h-4 w-4 transition-transform" ::class="open ? 'rotate-90' : ''" />
            </button>
        @else
            <span class="h-5 w-5 shrink-0" aria-hidden="true"></span>
        @endif

        {{-- Libellé (sélection) --}}
        <button
            type="button"
            wire:click="select('{{ $unit->id }}')"
            class="focus-ring flex min-w-0 flex-1 items-center gap-2 rounded text-left"
        >
            <span class="truncate text-sm">
                <span class="font-semibold {{ $isSelected ? 'text-primary-700' : 'text-ink' }}">{{ $unit->short_label ?: $unit->code }}</span>
                <span class="text-muted"> — {{ $unit->label }}</span>
            </span>
            @if ($unit->type)
                <x-badge :variant="$variant" size="sm">{{ $unit->type->label }}</x-badge>
            @endif
            @if ($hasChildren)
                <span class="inline-flex items-center rounded-full bg-canvas px-1.5 py-0.5 text-[11px] font-medium text-muted">{{ $children->count() }}</span>
            @endif
        </button>

        {{-- Actions --}}
        <div class="flex shrink-0 items-center gap-1 opacity-0 transition-opacity group-hover:opacity-100 focus-within:opacity-100">
            <button
                type="button"
                wire:click="select('{{ $unit->id }}')"
                class="focus-ring rounded-lg border border-transparent p-1.5 text-muted hover:bg-surface hover:text-primary-700"
                aria-label="Consulter l'unité"
            >
                <x-icon name="eye" class="h-4 w-4" />
            </button>
            @can('organization.manage')
                <button
                    type="button"
                    wire:click="openEdit('{{ $unit->id }}')"
                    class="focus-ring rounded-lg border border-transparent p-1.5 text-muted hover:bg-surface hover:text-primary-700"
                    aria-label="Modifier l'unité"
                >
                    <x-icon name="pencil" class="h-4 w-4" />
                </button>
                <button
                    type="button"
                    wire:click="openCreate('{{ $unit->id }}')"
                    class="focus-ring rounded-lg border border-transparent p-1.5 text-muted hover:bg-surface hover:text-primary-700"
                    aria-label="Ajouter une sous-unité"
                >
                    <x-icon name="plus" class="h-4 w-4" />
                </button>
            @endcan
        </div>
    </div>

    @if ($hasChildren)
        <div x-show="open" x-collapse class="divide-y divide-border">
            @foreach ($children as $child)
                @include('livewire.referentiels.partials.organization-tree', ['unit' => $child, 'depth' => $depth + 1])
            @endforeach
        </div>
    @endif
</div>
