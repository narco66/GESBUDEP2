<div class="relative hidden max-w-md flex-1 lg:block" x-data="{ open: @entangle('open') }">
    <x-form.search wire:model.live.debounce.300ms="query"
                   placeholder="Rechercher (engagement, besoin, fournisseur…)"
                   @focus="open = query.length >= 2" />

    @if ($open && strlen($query) >= 2)
        <div @click.outside="open = false" x-cloak
             class="absolute left-0 right-0 top-full z-40 mt-2 max-h-96 overflow-y-auto rounded-xl border border-border bg-surface py-1 shadow-lg">
            @php $hasResults = $results['needs']->isNotEmpty() || $results['commitments']->isNotEmpty() || $results['partners']->isNotEmpty() || $results['payments']->isNotEmpty(); @endphp

            @if ($hasResults)
                @if ($results['needs']->isNotEmpty())
                    <p class="px-4 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-muted-soft">Besoins</p>
                    @foreach ($results['needs'] as $need)
                        <a href="{{ route('depense.besoins.show', $need) }}" class="flex items-center gap-2 px-4 py-2 text-sm text-ink hover:bg-canvas">
                            <x-icon name="clipboard" class="h-4 w-4 shrink-0 text-muted-soft" />
                            <span class="truncate"><span class="font-medium">{{ $need->reference }}</span> — {{ Str::limit($need->subject, 40) }}</span>
                        </a>
                    @endforeach
                @endif

                @if ($results['commitments']->isNotEmpty())
                    <p class="px-4 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-muted-soft">Engagements</p>
                    @foreach ($results['commitments'] as $c)
                        <a href="{{ route('depense.engagements.show', $c) }}" class="flex items-center gap-2 px-4 py-2 text-sm text-ink hover:bg-canvas">
                            <x-icon name="flow" class="h-4 w-4 shrink-0 text-muted-soft" />
                            <span class="truncate font-medium">{{ $c->reference }}</span>
                        </a>
                    @endforeach
                @endif

                @if ($results['partners']->isNotEmpty())
                    <p class="px-4 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-muted-soft">Tiers</p>
                    @foreach ($results['partners'] as $p)
                        <span class="flex items-center gap-2 px-4 py-2 text-sm text-muted">
                            <x-icon name="briefcase" class="h-4 w-4 shrink-0 text-muted-soft" />
                            <span class="truncate"><span class="font-medium text-ink">{{ $p->code }}</span> — {{ $p->legal_name }}</span>
                        </span>
                    @endforeach
                @endif

                @if ($results['payments']->isNotEmpty())
                    <p class="px-4 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-muted-soft">Paiements</p>
                    @foreach ($results['payments'] as $pay)
                        <a href="{{ route('depense.paiements.show', $pay) }}" class="flex items-center gap-2 px-4 py-2 text-sm text-ink hover:bg-canvas">
                            <x-icon name="wallet" class="h-4 w-4 shrink-0 text-muted-soft" />
                            <span class="truncate font-medium">{{ $pay->reference }}</span>
                        </a>
                    @endforeach
                @endif
            @else
                <p class="px-4 py-6 text-center text-sm text-muted">Aucun résultat pour « {{ $query }} ».</p>
            @endif
        </div>
    @endif
</div>
