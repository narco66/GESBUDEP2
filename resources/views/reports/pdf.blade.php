@extends('pdf.layouts.base')
@section('title', $code.' — '.$title)

@php
    use App\Support\Format;
    $meta = $meta ?? [];
    $period = $meta['period'] ?? ($meta['periode'] ?? null);
    $devise = $meta['devise'] ?? Format::devise();
    $filters = $meta['filters'] ?? ($meta['filtres'] ?? []);
    // Détermine les colonnes numériques (1re ligne) et les colonnes de pourcentage (d'après l'en-tête).
    $firstRow = $rows[0] ?? [];
    $isNum = [];
    $isPct = [];
    foreach ($firstRow as $i => $cell) {
        $isNum[$i] = $i > 0 && is_numeric(str_replace([' ', ','], ['', '.'], (string) $cell));
        $h = mb_strtolower((string) ($headers[$i] ?? ''));
        $isPct[$i] = $isNum[$i] && (str_contains($h, 'taux') || str_contains($h, '%') || str_contains($h, 'pourcent'));
    }
@endphp

@section('body')
    @include('pdf.partials.header', ['meta' => array_filter([
        'Code rapport' => $code,
        'Date d\'édition' => Format::dateHeureFr($generatedAt),
        'Exercice' => $exercise->fiscal_year,
        'Devise' => $devise,
        'Période' => $period,
    ]), 'qr' => $qr ?? null])

    <h1 class="doc-title">{{ $title }}</h1>
    <div class="doc-subtitle">
        Exercice {{ $exercise->fiscal_year }}@if ($period) — {{ $period }}@endif
    </div>

    @if (!empty($filters))
        <table style="width:100%; border-collapse:collapse; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; margin-bottom:10px;">
            <tr><td style="padding:6px 10px; font-size:8.5px;">
                <strong class="muted">Filtres appliqués :</strong>
                @foreach ($filters as $k => $v)
                    <span class="muted" style="margin-right:12px;">{{ $k }} = <strong style="color:#0f172a;">{{ $v }}</strong></span>
                @endforeach
            </td></tr>
        </table>
    @endif

    <table class="data">
        <thead>
            <tr>
                @foreach ($headers as $i => $h)
                    <th class="{{ ($isNum[$i] ?? false) ? 'num' : '' }}">{{ $h }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                @php $isTotal = isset($row[0]) && preg_match('/^total/i', trim((string) $row[0])); @endphp
                <tr class="{{ $isTotal ? 'total' : '' }}">
                    @foreach ($row as $i => $cell)
                        @php
                            $num = $isNum[$i] ?? false;
                            $clean = str_replace([' ', ','], ['', '.'], (string) $cell);
                            if ($num && is_numeric($clean)) {
                                $display = ($isPct[$i] ?? false) ? Format::percent((float) $clean, 2) : Format::money((float) $clean);
                            } else {
                                $display = $cell;
                            }
                        @endphp
                        <td class="{{ $num ? 'num' : '' }}">{{ $display }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ max(1, count($headers)) }}" class="muted center" style="padding:16px;">Aucune donnée pour les critères sélectionnés.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="muted" style="font-size:8px; margin-top:8px;">Note : les montants sont exprimés en {{ $devise }}.</p>

    {{-- Bloc de géné, aligné au modèle d'état officiel --}}
    <table style="width:100%; border-collapse:collapse; margin-top:18px; font-size:8px;">
        <tr>
            <td class="muted" style="width:50%;">Source : Système GESBUDEP{{ !empty($authId) ? ' · ID : '.$authId : '' }}</td>
            <td class="muted" style="width:50%; text-align:right;">Généré par : {{ $generatedBy ?? '—' }} · Imprimé le : {{ Format::dateHeureFr($generatedAt) }}</td>
        </tr>
    </table>
@endsection
