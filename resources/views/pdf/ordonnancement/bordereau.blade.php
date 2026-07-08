@extends('pdf.layouts.base')
@section('title', 'Bordereau de mandats '.$batch->reference)

@php
    use App\Support\Format;
    $year = $batch->exercise?->fiscal_year;
    $edit = Format::dateHeureFr($generatedAt);
    $statusMap = [
        'draft' => ['EN PRÉPARATION', 'badge-warn', 'En préparation (non transmis)'],
        'transmitted' => ['TRANSMIS', 'badge-ok', 'Transmis au comptable'],
        'acknowledged' => ['RÉCEPTIONNÉ', 'badge-ok', 'Réceptionné par le comptable'],
        'taken_charge' => ['PRIS EN CHARGE', 'badge-ok', 'Totalement pris en charge'],
        'partially_taken_charge' => ['PARTIEL', 'badge-warn', 'Partiellement pris en charge'],
        'returned' => ['RETOURNÉ', 'badge-danger', 'Retourné'],
    ];
    [$statusLabel, $statusBadge, $statusText] = $statusMap[$batch->status] ?? ['PROVISOIRE', 'badge-warn', 'Édition provisoire'];
@endphp

@section('body')
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-BORDEREAU-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '1 / 1',
    ]])

    <h1 class="doc-title">Bordereau de transmission des mandats</h1>
    <div class="doc-subtitle">EXERCICE BUDGÉTAIRE {{ $year }}</div>

    <table class="ref-banner" style="width:100%; border-collapse:collapse;">
        <tr>
            <td>
                <span class="ref-id">N° BORDEREAU : {{ $batch->reference }}</span><br>
                <span class="ref-sub">{{ $batch->items_count }} mandat(s) — Date : {{ Format::dateFr($batch->batch_date) }}</span>
            </td>
            <td class="right"><span class="badge {{ $statusBadge }}">{{ $statusLabel }}</span></td>
        </tr>
    </table>

    <div class="section">
        <div class="section-title">Transmission</div>
        <div class="section-body">
            <table class="kv" style="width:100%;">
                <tr><td class="k" style="width:22%;">Transmis par (ordonnateur)</td><td class="v">{{ $d['transmis_par'] }}</td><td class="k" style="width:14%;">Le</td><td class="v">{{ $d['transmis_le'] }}</td></tr>
                <tr><td class="k">Reçu par (comptable)</td><td class="v">{{ $d['recu_par'] }}</td><td class="k">Le</td><td class="v">{{ $d['recu_le'] }}</td></tr>
                <tr><td class="k">Canal</td><td class="v">{{ $d['canal'] }}</td><td class="k">Statut</td><td class="v conform">{{ $statusText }}</td></tr>
            </table>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Mandats transmis</div>
        <div class="section-body">
            <table class="data" style="width:100%;">
                <thead>
                    <tr><th style="width:6%;">#</th><th>Ordonnancement</th><th>Bénéficiaire</th><th style="width:22%;" class="num">Montant</th></tr>
                </thead>
                <tbody>
                    @foreach ($batch->items as $i => $item)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $item->paymentOrder?->reference ?? '—' }}</td>
                            <td>{{ $item->paymentOrder?->beneficiary_name ?? $item->paymentOrder?->liquidation?->commitment?->thirdParty?->legal_name ?? '—' }}</td>
                            <td class="num">{{ Format::montant($item->amount) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total"><td colspan="3">TOTAL DU BORDEREAU</td><td class="num">{{ Format::montant($batch->total_amount) }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <table style="width:100%; border-collapse:collapse; margin-top:8px;">
        <tr>
            <td style="width:65%; vertical-align:top;">
                <div class="box-green">
                    Document officiel généré par GESBUDEP — Commission de la CEEAC.<br>
                    Empreinte : <strong>{{ $d['empreinte'] }}</strong><br>
                    Le présent bordereau, une fois transmis, est immuable et archivé dans la GED.
                </div>
            </td>
            <td style="width:35%; vertical-align:top; text-align:center;">
                @if ($d['qr'])<img src="{{ $d['qr'] }}" alt="QR" style="width:90px; height:90px;"><br>@endif
                <span class="muted" style="font-size:8px;">Vérification d'authenticité</span>
            </td>
        </tr>
    </table>
@endsection
