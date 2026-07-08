{{--
    <x-besoin-actions> — Menu d'actions contextuel (⋮) d'une expression de besoin.
    Prop : need (App\Models\Need)
--}}
@props(['need'])

@php
    $mi = 'flex w-full items-center gap-2.5 px-3 py-2 text-sm text-ink transition hover:bg-canvas focus-ring';
    $miDanger = 'flex w-full items-center gap-2.5 px-3 py-2 text-sm text-danger-600 transition hover:bg-danger-50 focus-ring';
    $miSuccess = 'flex w-full items-center gap-2.5 px-3 py-2 text-sm text-success-700 transition hover:bg-success-50 focus-ring';
@endphp

<div x-data="{ open: false }" @keydown.escape.window="open = false" class="relative inline-block text-left">
    <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="menu"
            class="focus-ring inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border text-muted transition hover:bg-canvas hover:text-ink"
            title="Actions" aria-label="Actions sur ce besoin">
        <x-icon name="dots-vertical" class="h-5 w-5" />
    </button>

    <div x-show="open" x-cloak @click.outside="open = false" x-transition.opacity.duration.150ms
         class="absolute right-0 z-50 mt-1 w-52 rounded-lg border border-border bg-surface py-1 text-left shadow-lg"
         role="menu" aria-orientation="vertical">
        @can('view', $need)
            <a href="{{ route('depense.besoins.show', $need) }}" wire:navigate class="{{ $mi }}" role="menuitem">
                <x-icon name="eye" class="h-4 w-4 text-muted-soft" /> Consulter
            </a>
            <a href="{{ route('depense.besoins.pdf', $need) }}" class="{{ $mi }}" role="menuitem">
                <x-icon name="printer" class="h-4 w-4 text-muted-soft" /> Fiche PDF
            </a>
        @endcan

        @can('editViaForm', $need)
            <div class="my-1 border-t border-border"></div>
            <a href="{{ route('depense.besoins.edit', $need) }}" wire:navigate class="{{ $mi }}" role="menuitem">
                <x-icon name="pencil" class="h-4 w-4 text-muted-soft" /> Modifier
            </a>
        @endcan

        @can('correct', $need)
            <a href="{{ route('depense.besoins.correct', $need) }}" wire:navigate class="{{ $mi }}" role="menuitem">
                <x-icon name="pencil-square" class="h-4 w-4 text-muted-soft" /> Corriger
            </a>
        @endcan

        @if ($need->status === 'draft')
            @can('submit', $need)
                <button type="button" wire:click="submit('{{ $need->id }}')" @click="open = false" class="{{ $mi }}" role="menuitem">
                    <x-icon name="paper-airplane" class="h-4 w-4 text-muted-soft" /> Soumettre
                </button>
            @endcan
            @can('deleteDraft', $need)
                <button type="button" wire:click="deleteDraft('{{ $need->id }}')" wire:confirm="Supprimer définitivement ce brouillon ?"
                        @click="open = false" class="{{ $miDanger }}" role="menuitem">
                    <x-icon name="trash" class="h-4 w-4" /> Supprimer le brouillon
                </button>
            @endcan
        @endif

        @can('cancelDirect', $need)
            @if ($need->status !== 'draft')<div class="my-1 border-t border-border"></div>@endif
            <button type="button" wire:click="cancel('{{ $need->id }}')" wire:confirm="Annuler définitivement ce besoin ?"
                    @click="open = false" class="{{ $miDanger }}" role="menuitem">
                <x-icon name="x-circle" class="h-4 w-4" /> Annuler
            </button>
        @endcan

        @if ($need->status === 'submitted')
            @can('needs.validate')
                <div class="my-1 border-t border-border"></div>
                <button type="button" wire:click="review('{{ $need->id }}')" @click="open = false" class="{{ $mi }}" role="menuitem">
                    <x-icon name="clipboard" class="h-4 w-4 text-muted-soft" /> Prendre en revue
                </button>
            @endcan
        @endif

        @if (in_array($need->status, ['submitted', 'in_review']))
            @can('needs.validate')
                @if ($need->status !== 'submitted')<div class="my-1 border-t border-border"></div>@endif
                <button type="button" wire:click="approve('{{ $need->id }}')" @click="open = false" class="{{ $miSuccess }}" role="menuitem">
                    <x-icon name="check-circle" class="h-4 w-4" /> Approuver
                </button>
                @can('returnForCorrection', $need)
                    <button type="button" wire:click="openReason('return', '{{ $need->id }}')" @click="open = false" class="{{ $mi }}" role="menuitem">
                        <x-icon name="arrow-uturn-left" class="h-4 w-4 text-muted-soft" /> Retourner
                    </button>
                @endcan
                <button type="button" wire:click="openReason('reject', '{{ $need->id }}')" @click="open = false" class="{{ $miDanger }}" role="menuitem">
                    <x-icon name="x-circle" class="h-4 w-4" /> Rejeter
                </button>
            @endcan
        @endif
    </div>
</div>
