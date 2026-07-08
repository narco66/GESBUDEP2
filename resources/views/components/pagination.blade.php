{{--
    <x-pagination> — Pagination stylée pour un paginateur Laravel/Livewire.
    Props : paginator (LengthAwarePaginator), label (nom de l'entité au pluriel)
    Usage : <x-pagination :paginator="$exercises" label="exercices" />
--}}
@props(['paginator', 'label' => 'éléments'])

@if ($paginator && $paginator->total() > 0)
    <div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-between gap-3 text-sm text-muted sm:flex-row']) }}>
        <p>
            Affichage de <span class="font-medium text-ink">{{ $paginator->firstItem() }}</span>
            à <span class="font-medium text-ink">{{ $paginator->lastItem() }}</span>
            sur <span class="font-medium text-ink">{{ $paginator->total() }}</span> {{ $label }}
        </p>

        @if ($paginator->hasPages())
            <nav class="flex items-center gap-1" role="navigation" aria-label="Pagination">
                <button type="button" wire:click="previousPage" @disabled($paginator->onFirstPage())
                        class="focus-ring rounded-lg border border-border p-2 text-muted hover:bg-canvas disabled:opacity-40" aria-label="Page précédente">
                    <x-icon name="chevron-left" class="h-4 w-4" />
                </button>

                @foreach ($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $page => $url)
                    <button type="button" wire:click="gotoPage({{ $page }})"
                            @if ($page === $paginator->currentPage()) aria-current="page" @endif
                            class="focus-ring h-9 min-w-9 rounded-lg border px-2 text-sm font-medium
                                {{ $page === $paginator->currentPage() ? 'border-primary-700 bg-primary-700 text-white' : 'border-border text-muted hover:bg-canvas' }}">
                        {{ $page }}
                    </button>
                @endforeach

                <button type="button" wire:click="nextPage" @disabled(! $paginator->hasMorePages())
                        class="focus-ring rounded-lg border border-border p-2 text-muted hover:bg-canvas disabled:opacity-40" aria-label="Page suivante">
                    <x-icon name="chevron-right" class="h-4 w-4" />
                </button>
            </nav>
        @endif
    </div>
@endif
