{{--
    <x-table> — Tableau de données (défilement horizontal maîtrisé, en-tête stylé).
    Props :
      navy    : en-tête sur bandeau navy (états/rapports)
      heads   : tableau de libellés d'en-tête (raccourci). Pour un contrôle fin,
                utiliser le slot $head à la place.
    Slots :
      $head   : contenu du <thead> (une ligne <tr> de <th>) — prioritaire sur `heads`
      $slot   : lignes du <tbody>
      $footer : pied (pagination…) rendu sous le tableau
    Colonnes numériques : ajouter la classe `num` sur th/td.
    Ligne total : classe `total-row` sur le <tr>.
    Usage : voir /design/showcase.
--}}
@props(['navy' => false, 'heads' => []])

<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-xl border border-border bg-surface shadow-sm']) }}>
    <div class="overflow-x-auto">
        <table class="gb-table {{ $navy ? 'gb-table--navy' : '' }}">
            <thead>
                @isset($head)
                    {{ $head }}
                @else
                    <tr>
                        @foreach ($heads as $h)
                            <th @class(['num' => is_array($h) && ($h['num'] ?? false)])>{{ is_array($h) ? $h['label'] : $h }}</th>
                        @endforeach
                    </tr>
                @endisset
            </thead>
            <tbody>
                {{ $slot }}
            </tbody>
        </table>
    </div>
    @isset($footer)
        <div class="border-t border-border px-4 py-3">{{ $footer }}</div>
    @endisset
</div>
