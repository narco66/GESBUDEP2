{{--
    <x-breadcrumb> — Fil d'Ariane.
    Usage : <x-breadcrumb :items="[['label'=>'Accueil','url'=>route('dashboard')], ['label'=>'Engagements']]" />
    Le dernier élément (sans url) est marqué page courante.
--}}
@props(['items' => []])

@if (count($items))
    <nav aria-label="Fil d'Ariane" {{ $attributes->merge(['class' => 'mb-2 flex flex-wrap items-center gap-1 text-sm text-muted']) }}>
        @foreach ($items as $index => $crumb)
            @if ($index > 0)
                <x-icon name="chevron-right" class="h-3.5 w-3.5 text-muted-soft" />
            @endif
            @if (isset($crumb['url']) && ! $loop->last)
                <a href="{{ $crumb['url'] }}" class="focus-ring rounded px-0.5 hover:text-ink">{{ $crumb['label'] }}</a>
            @else
                <span @if ($loop->last) aria-current="page" @endif class="px-0.5 font-medium text-ink">{{ $crumb['label'] }}</span>
            @endif
        @endforeach
    </nav>
@endif
