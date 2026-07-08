@extends('pdf.layouts.base')
@section('title', 'Fiche de liquidation '.$liquidation->reference)

@php
    use App\Support\Format;
    $year = $liquidation->exercise?->fiscal_year;
    $edit = Format::dateHeureFr($generatedAt);
    // Libellé/état de l'édition (Lot 8) : la fiche opposable est « VALIDÉE » ; les autres états sont signalés.
    $statusMap = [
        'validated' => ['VALIDÉE', 'badge-ok', 'Validée et opposable'],
        'accounted' => ['COMPTABILISÉE', 'badge-ok', 'Comptabilisée'],
        'transmitted' => ['TRANSMISE', 'badge-ok', 'Transmise à l\'ordonnancement'],
        'rejected' => ['REJETÉE', 'badge-danger', 'Rejetée'],
        'visa_refused' => ['VISA REFUSÉ', 'badge-danger', 'Visa refusé'],
        'cancelled' => ['ANNULÉE', 'badge-danger', 'Annulée'],
        'rectified' => ['RECTIFIÉE', 'badge-warn', 'Rectifiée (remplacée)'],
        'suspended' => ['SUSPENDUE', 'badge-warn', 'Suspendue'],
    ];
    [$statusLabel, $statusBadge, $statusText] = $statusMap[$liquidation->status] ?? ['PROVISOIRE', 'badge-warn', 'Édition provisoire (non validée)'];
@endphp

@section('body')
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-FICHE-LIQ-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '1 / 1',
    ]])

    <h1 class="doc-title">Fiche de liquidation</h1>
    <div class="doc-subtitle">EXERCICE BUDGÉTAIRE {{ $year }}</div>

    <table class="ref-banner" style="width:100%; border-collapse:collapse;">
        <tr>
            <td>
                <span class="ref-id">N° LIQUIDATION : {{ $liquidation->reference }}</span><br>
                <span class="ref-sub">Engagement : {{ $d['engagement'] }} — Besoin : {{ $d['besoin'] }}</span>
            </td>
            <td class="right"><span class="badge {{ $statusBadge }}">{{ $statusLabel }}</span></td>
        </tr>
    </table>

    <div class="section">
        <div class="section-title">Informations générales</div>
        <div class="section-body">
            <table class="kv" style="width:100%;">
                <tr><td class="k" style="width:22%;">Structure bénéficiaire</td><td class="v">{{ $d['structure'] }}</td></tr>
                <tr><td class="k">Objet de la dépense</td><td class="v">{{ $d['objet'] }}</td></tr>
                <tr><td class="k">Tiers / Fournisseur</td><td class="v">{{ $d['tiers'] }} @if ($d['tiers_code'])({{ $d['tiers_code'] }})@endif</td></tr>
                <tr><td class="k">Imputation budgétaire</td><td class="v">{{ $d['imputation'] }}</td></tr>
                <tr><td class="k">Facture</td><td class="v">{{ $liquidation->invoice_reference ?? '—' }} @if ($liquidation->invoice_date)— {{ Format::dateFr($liquidation->invoice_date) }}@endif</td></tr>
                <tr><td class="k">Nature de liquidation</td><td class="v">{{ ['unique' => 'Unique', 'partial' => 'Partielle', 'definitive' => 'Définitive', 'rectificative' => 'Rectificative'][$liquidation->liquidation_type] ?? $liquidation->liquidation_type }}</td></tr>
                <tr><td class="k">Statut</td><td class="v conform">{{ $statusText }}</td></tr>
            </table>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Décompte de la liquidation</div>
        <div class="section-body">
            <table class="data" style="width:100%;">
                <tr><td>Montant engagé (net)</td><td class="num">{{ Format::montant($d['montant_engage']) }}</td></tr>
                <tr><td>Montant brut liquidable</td><td class="num">{{ Format::montant($liquidation->gross_amount) }}</td></tr>
                <tr><td>TVA retenue à la source</td><td class="num">− {{ Format::montant($liquidation->taxes_amount) }}</td></tr>
                <tr><td>Retenue de garantie</td><td class="num">− {{ Format::montant($liquidation->retention_guarantee) }}</td></tr>
                <tr><td>Retenue fiscale</td><td class="num">− {{ Format::montant($liquidation->retention_fiscal) }}</td></tr>
                <tr><td>Retenue sociale</td><td class="num">− {{ Format::montant($liquidation->retention_social) }}</td></tr>
                <tr><td>Pénalités</td><td class="num">− {{ Format::montant($liquidation->penalties_amount) }}</td></tr>
                <tr><td>Avances récupérées</td><td class="num">− {{ Format::montant($liquidation->advances_amount) }}</td></tr>
                <tr><td>Avoirs</td><td class="num">− {{ Format::montant($liquidation->credit_notes_amount) }}</td></tr>
                <tr><td>Remises</td><td class="num">− {{ Format::montant($liquidation->discounts_amount) }}</td></tr>
                <tr class="total"><td>MONTANT NET À PAYER</td><td class="num">{{ Format::montant($liquidation->net_amount) }}</td></tr>
            </table>
            <p class="muted" style="margin-top:6px; font-style:italic;">Arrêté à la somme de : {{ $d['montant_lettres'] }}.</p>
        </div>
    </div>

    <table style="width:100%; border-collapse:collapse; margin-top:8px;">
        <tr>
            <td style="width:65%; vertical-align:top;">
                <div class="box-green">
                    Document officiel généré par GESBUDEP — Commission de la CEEAC.<br>
                    Empreinte : <strong>{{ $d['empreinte'] }}</strong><br>
                    La présente fiche de liquidation, une fois validée, est immuable et archivée dans la GED.
                </div>
            </td>
            <td style="width:35%; vertical-align:top; text-align:center;">
                <img src="{{ $d['qr'] }}" alt="QR" style="width:90px; height:90px;"><br>
                <span class="muted" style="font-size:8px;">Vérification d'authenticité</span>
            </td>
        </tr>
    </table>
@endsection
