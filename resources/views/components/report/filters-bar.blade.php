{{--
    <x-report.filters-bar> — Bandeau « Filtres appliqués » (aperçus de rapport).
    Props : filters (['Exercice'=>'2026', 'Période'=>'…', …])
    Usage : <x-report.filters-bar :filters="['Exercice'=>'2026','Devise'=>'FCFA']" />
--}}
@props(['filters' => []])

<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-border bg-canvas-subtle px-4 py-2.5 text-xs']) }}>
    <span class="flex items-center gap-1.5 font-semibold text-muted">
        <x-icon name="filter" class="h-3.5 w-3.5" /> Filtres appliqués :
    </span>
    @foreach ($filters as $label => $value)
        <span class="text-muted"><span class="text-muted-soft">{{ $label }} =</span> <span class="font-medium text-ink">{{ $value }}</span></span>
    @endforeach
</div>
