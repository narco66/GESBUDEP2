@extends('pdf.layouts.base')
@section('title', 'Nomenclature budgétaire par nature économique')

@push('styles')
<style>
    table.nom { width: 100%; border-collapse: collapse; }
    table.nom th { background: #001529; color: #fff; font-size: 8px; font-weight: bold; padding: 5px 6px; text-align: left; }
    table.nom td { border-bottom: 1px solid #e2e8f0; padding: 4px 6px; font-size: 8.5px; vertical-align: top; }
    table.nom .c { width: 46px; text-align: center; white-space: nowrap; }
    /* Titre (niveau 1) */
    table.nom tr.lvl1 td { background: #dbeafe; color: #001529; font-weight: bold; font-size: 9px; }
    /* Article (niveau 2) */
    table.nom tr.lvl2 td { background: #dcfce7; color: #15803d; font-weight: bold; }
    /* Paragraphe (niveau 3) */
    table.nom tr.lvl3 td.lbl { color: #0f172a; }
    /* Rubrique (niveau 4) */
    table.nom tr.lvl4 td.lbl { color: #334155; }
    table.nom .code { font-weight: bold; color: #1e3a8a; }
</style>
@endpush

@section('body')
    @include('pdf.partials.header', ['meta' => array_filter([
        'Code rapport' => $code,
        'Date d\'édition' => \App\Support\Format::dateHeureFr($generatedAt),
        'Exercice' => $exercise?->fiscal_year,
    ]), 'qr' => $qr ?? null])

    <h1 class="doc-title">Nomenclature budgétaire par nature économique</h1>
    <div class="doc-subtitle">Commission de la CEEAC{{ $exercise ? ' — Exercice '.$exercise->fiscal_year : '' }}</div>

    <table class="nom">
        <thead>
            <tr>
                <th class="c">Titre</th>
                <th class="c">Article</th>
                <th class="c">Parag.</th>
                <th class="c">Rubrique</th>
                <th>Intitulé</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $r)
                <tr class="lvl{{ $r['level'] }}">
                    <td class="c code">{{ $r['level'] === 1 ? '■' : '' }}</td>
                    <td class="c code">{{ $r['article'] }}</td>
                    <td class="c code">{{ $r['paragraphe'] }}</td>
                    <td class="c code">{{ $r['rubrique'] }}</td>
                    <td class="lbl">{{ $r['level'] === 1 ? $r['titre'].' : ' : '' }}{{ $r['label'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="center muted" style="padding:16px;">Aucune nomenclature active pour l'exercice courant.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table style="width:100%; border-collapse:collapse; margin-top:14px; font-size:8px;">
        <tr>
            <td class="muted" style="width:50%;">Source : Système GESBUDEP</td>
            <td class="muted" style="width:50%; text-align:right;">Généré par : {{ $generatedBy }} · Imprimé le : {{ \App\Support\Format::dateHeureFr($generatedAt) }}</td>
        </tr>
    </table>
@endsection
