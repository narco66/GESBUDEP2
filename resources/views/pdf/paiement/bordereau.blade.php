@extends('pdf.layouts.base')
@section('title', 'Bordereau de virements '.$batch->reference)

@php
    use App\Support\Format;
    $year = $batch->exercise?->fiscal_year;
    $edit = Format::dateHeureFr($generatedAt);
    $statusMap = [
        'draft' => ['EN PRÉPARATION', 'badge-warn', 'En préparation'],
        'in_signature' => ['EN SIGNATURE', 'badge-warn', 'En cours de signature'],
        'signed' => ['SIGNÉ', 'badge-ok', 'Signé (prêt à transmettre)'],
        'transmitted' => ['TRANSMIS', 'badge-ok', 'Transmis à la banque'],
        'executed' => ['EXÉCUTÉ', 'badge-ok', 'Exécuté'],
        'partially_executed' => ['PARTIEL', 'badge-warn', 'Partiellement exécuté'],
        'rejected' => ['REJETÉ', 'badge-danger', 'Rejeté par la banque'],
    ];
    [$statusLabel, $statusBadge, $statusText] = $statusMap[$batch->status] ?? ['PROVISOIRE', 'badge-warn', 'Édition provisoire'];
@endphp

@section('body')
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-BORD-VIR-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '1 / 1',
    ]])

    <h1 class="doc-title">Bordereau de virements</h1>
    <div class="doc-subtitle">EXERCICE BUDGÉTAIRE {{ $year }}</div>

    <table class="ref-banner" style="width:100%; border-collapse:collapse;">
        <tr>
            <td>
                <span class="ref-id">N° LOT : {{ $batch->reference }}</span><br>
                <span class="ref-sub">{{ $batch->items_count }} virement(s) — Compte payeur : {{ $d['compte_payeur'] }}</span>
            </td>
            <td class="right"><span class="badge {{ $statusBadge }}">{{ $statusLabel }}</span></td>
        </tr>
    </table>

    <div class="section">
        <div class="section-title">Transmission</div>
        <div class="section-body">
            <table class="kv" style="width:100%;">
                <tr><td class="k" style="width:22%;">Compte payeur</td><td class="v">{{ $d['compte_payeur'] }} @if ($d['banque'] !== '—')— {{ $d['banque'] }}@endif</td></tr>
                <tr><td class="k">Signataire(s)</td><td class="v">{{ $d['signataires'] }}</td></tr>
                <tr><td class="k">Transmis le</td><td class="v">{{ $d['transmis_le'] }}</td></tr>
                <tr><td class="k">Statut</td><td class="v conform">{{ $statusText }}</td></tr>
            </table>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Virements du lot</div>
        <div class="section-body">
            <table class="data" style="width:100%;">
                <thead>
                    <tr><th style="width:6%;">#</th><th>Paiement</th><th>Bénéficiaire</th><th>Compte crédité</th><th style="width:20%;" class="num">Montant</th></tr>
                </thead>
                <tbody>
                    @foreach ($batch->items as $i => $item)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $item->payment?->reference ?? '—' }}</td>
                            <td>{{ $item->payment?->paymentOrder?->beneficiary_name ?? $item->payment?->paymentOrder?->liquidation?->commitment?->thirdParty?->legal_name ?? '—' }}</td>
                            <td>{{ $item->payment?->bankAccount?->iban_or_account ?? '—' }}</td>
                            <td class="num">{{ Format::montant($item->amount) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total"><td colspan="4">TOTAL DU LOT</td><td class="num">{{ Format::montant($batch->total_amount) }}</td></tr>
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
