@php
    $papItem = $papItems->get($node->id);
    $children = $node->children ?? collect();
    $hasChildren = ($children instanceof \Countable ? count($children) : $children->count()) > 0;
    $indent = $depth * 16 + 12;
    $lvl = $node->nodeType?->level_no;
    $dotColor = [1 => 'bg-primary-600', 2 => 'bg-success-600', 3 => 'bg-violet-600', 4 => 'bg-warning-500'][$lvl] ?? 'bg-muted-soft';
    $isSelected = $selectedId === $node->id;
@endphp

<div x-data="{ open: {{ $depth < 2 ? 'true' : 'false' }} }" wire:key="node-{{ $node->id }}">
    <div @class([
            'group flex items-center gap-1.5 pr-3 transition',
            'bg-primary-50 border-l-2 border-primary-700' => $isSelected,
            'border-l-2 border-transparent hover:bg-canvas' => ! $isSelected,
        ])
        style="padding-left: {{ $indent }}px">
        @if ($hasChildren)
            <button type="button" x-on:click="open = ! open"
                    class="focus-ring flex h-6 w-6 shrink-0 items-center justify-center rounded text-muted-soft hover:text-ink"
                    :aria-expanded="open.toString()" aria-label="Développer / réduire">
                <x-icon name="chevron-right" class="h-4 w-4 transition-transform" x-bind:class="open ? 'rotate-90' : ''" />
            </button>
        @else
            <span class="h-6 w-6 shrink-0"></span>
        @endif

        <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dotColor }}" aria-hidden="true"></span>

        <button type="button" wire:click="select('{{ $node->id }}')"
                class="focus-ring flex flex-1 items-center gap-2 rounded py-2 text-left text-sm">
            <span class="rounded bg-canvas px-1.5 py-0.5 font-mono text-[11px] text-muted">{{ $node->code }}</span>
            <span class="flex-1 truncate {{ $isSelected ? 'font-semibold text-ink' : 'text-ink-soft' }}">{{ $node->label }}</span>
            @if ($papItem)
                <span class="shrink-0 text-xs font-semibold tabular text-success-700">@montant($papItem->planned_cost)</span>
            @endif
        </button>
    </div>

    @if ($hasChildren)
        <div x-show="open" x-cloak>
            @foreach ($children as $child)
                @include('livewire.planification.partials.rbm-tree', ['node' => $child, 'papItems' => $papItems, 'depth' => $depth + 1])
            @endforeach
        </div>
    @endif
</div>
