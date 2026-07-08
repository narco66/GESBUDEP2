@extends('pdf.layouts.base')
@section('title', 'Budget consolidé — hors PAP et PAP')

@push('styles')
<style>
    table.bud { width: 100%; border-collapse: collapse; margin: 2px 0 10px; }
    table.bud th { background: #001529; color: #fff; font-size: 8px; font-weight: bold; padding: 5px 6px; text-align: left; }
    table.bud td { border-bottom: 1px solid #e2e8f0; padding: 4px 6px; font-size: 8.5px; }
    table.bud .code { font-weight: bold; color: #1e3a8a; width: 62px; }
    table.bud .ref { color: #64748b; width: 52px; text-align: center; }
    table.bud .num { text-align: right; white-space: nowrap; }
    table.bud tr.grp td { background: #dbeafe; color: #001529; font-weight: bold; font-size: 9px; }
    table.bud tr.grp.pap td { background: #ccfbf1; }
    table.bud tr.sub td { background: #f1f5f9; font-weight: bold; }
    .recap td { text-align: center; padding: 9px 6px; border: 1px solid #e2e8f0; }
    .recap .lbl { font-size: 8px; color: #64748b; display: block; margin-bottom: 2px; }
    .recap .val { font-size: 12px; font-weight: bold; color: #001529; }
    .recap td.hl .val { color: #15803d; }
    .recap .plus { font-size: 16px; color: #94a3b8; font-weight: bold; }
</style>
@endpush

@section('body')
    @include('pdf.partials.header', ['meta' => array_filter([
        'Code rapport' => $code,
        "Date d'édition" => \App\Support\Format::dateHeureFr($generatedAt),
        'Exercice' => $exercise?->fiscal_year,
    ]), 'qr' => $qr ?? null])

    <h1 class="doc-title">Budget consolidé {{ $exercise?->fiscal_year }}</h1>
    <div class="doc-subtitle">Commission de la CEEAC — Budget hors PAP et rattaché au Plan Annuel de Performance</div>

    {{-- Bandeau de consolidation --}}
    <table class="recap" style="width:100%; border-collapse:collapse; margin-bottom:14px;">
        <tr>
            <td style="width:30%;">
                <span class="lbl">Budget hors PAP</span>
                <span class="val">{{ \App\Support\Format::money($horsPapTotal) }}</span>
            </td>
            <td style="width:5%;"><span class="plus">+</span></td>
            <td style="width:30%;">
                <span class="lbl">Budget PAP</span>
                <span class="val">{{ \App\Support\Format::money($papTotal) }}</span>
            </td>
            <td style="width:5%;"><span class="plus">=</span></td>
            <td style="width:30%;" class="hl">
                <span class="lbl">Total affiché</span>
                <span class="val">{{ \App\Support\Format::money($displayedTotal) }}</span>
            </td>
        </tr>
    </table>

    <table class="bud">
        <thead>
            <tr>
                <th class="code">Code</th>
                <th>Libellé</th>
                <th class="ref">Nat./Act.</th>
                <th class="num">Révisé</th>
                <th class="num">Exécuté</th>
                <th class="num">Disponible</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($groups as $key => $group)
                @continue(empty($group['lines']))
                <tr class="grp {{ $key === 'pap' ? 'pap' : '' }}">
                    <td colspan="3">{{ $group['label'] }}</td>
                    <td class="num" colspan="3">{{ \App\Support\Format::money($group['total']) }}</td>
                </tr>
                @foreach ($group['lines'] as $line)
                    <tr>
                        <td class="code">{{ $line['code'] }}</td>
                        <td>{{ $line['label'] }}</td>
                        <td class="ref">{{ $line['ref'] ?: '—' }}</td>
                        <td class="num">{{ \App\Support\Format::money($line['revised']) }}</td>
                        <td class="num">{{ \App\Support\Format::money($line['executed']) }}</td>
                        <td class="num">{{ \App\Support\Format::money($line['available']) }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="sub">
                <td colspan="3">Total affiché</td>
                <td class="num">{{ \App\Support\Format::money($displayedTotal) }}</td>
                <td class="num" colspan="2"></td>
            </tr>
        </tbody>
    </table>

    <table style="width:100%; border-collapse:collapse; margin-top:10px; font-size:8px;">
        <tr>
            <td class="muted" style="width:50%;">Source : Système GESBUDEP — version budgétaire courante (données réelles)</td>
            <td class="muted" style="width:50%; text-align:right;">Généré par : {{ $generatedBy }} · Imprimé le : {{ \App\Support\Format::dateHeureFr($generatedAt) }}</td>
        </tr>
    </table>
@endsection
