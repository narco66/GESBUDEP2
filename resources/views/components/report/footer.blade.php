{{--
    <x-report.footer> — Pied de page officiel des aperçus de rapport.
    Props : generatedBy, printedAt, source
    Usage : <x-report.footer generatedBy="Narcisse ODOUA" printedAt="12/06/2026 11:15" />
--}}
@props(['generatedBy' => null, 'printedAt' => null, 'source' => 'Système GESBUDEP'])

<div {{ $attributes->merge(['class' => 'mt-6 grid grid-cols-1 gap-2 border-t border-border pt-3 text-[11px] text-muted-soft sm:grid-cols-3']) }}>
    <div>
        <p class="font-semibold text-muted">Document officiel — GESBUDEP</p>
        <p>Toute modification non autorisée est passible de sanctions.</p>
    </div>
    <div class="sm:text-center">
        <p>Source : {{ $source }}</p>
    </div>
    <div class="sm:text-right">
        @if ($generatedBy)<p>Généré par : {{ $generatedBy }}</p>@endif
        @if ($printedAt)<p>Imprimé le : {{ $printedAt }}</p>@endif
    </div>
</div>
