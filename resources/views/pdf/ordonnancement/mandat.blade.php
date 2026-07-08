@extends('pdf.layouts.base')
@section('title', 'Mandat de paiement '.$order->reference)

@php
    use App\Support\Format;
    $year = $order->exercise?->fiscal_year;
    $edit = Format::dateHeureFr($generatedAt);
    // Libellé/état de l'édition (Lot 8) : le mandat opposable est « SIGNÉ / ÉMIS » ; les autres états sont signalés.
    $statusMap = [
        'signed' => ['MANDAT SIGNÉ', 'badge-ok', 'Mandat signé par l\'ordonnateur'],
        'issued' => ['ÉMIS', 'badge-ok', 'Ordre de paiement émis'],
        'transmitted' => ['TRANSMIS', 'badge-ok', 'Transmis au comptable'],
        'received' => ['REÇU', 'badge-ok', 'Reçu par le comptable'],
        'taken_charge' => ['PRIS EN CHARGE', 'badge-ok', 'Pris en charge par le comptable'],
        'paid' => ['PAYÉ', 'badge-ok', 'Payé'],
        'executed' => ['EXÉCUTÉ', 'badge-ok', 'Exécuté'],
        'rejected' => ['REJETÉ', 'badge-danger', 'Rejeté'],
        'rejected_by_accountant' => ['REJETÉ (COMPTABLE)', 'badge-danger', 'Rejeté par le comptable'],
        'visa_refused' => ['VISA REFUSÉ', 'badge-danger', 'Visa refusé'],
        'cancelled' => ['ANNULÉ', 'badge-danger', 'Annulé'],
        'rectified' => ['RECTIFIÉ', 'badge-warn', 'Rectifié (remplacé)'],
        'reissued' => ['RÉÉMIS', 'badge-warn', 'Réémis (remplacé)'],
        'suspended' => ['SUSPENDU', 'badge-warn', 'Suspendu'],
    ];
    [$statusLabel, $statusBadge, $statusText] = $statusMap[$order->status] ?? ['PROVISOIRE', 'badge-warn', 'Édition provisoire (non signée)'];
    $typeMap = ['unique' => 'Unique', 'partial' => 'Partiel', 'definitive' => 'Définitif', 'rectificative' => 'Rectificatif', 'reissue' => 'Réémission'];
@endphp

@section('body')
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-MANDAT-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '1 / 1',
    ]])

    <h1 class="doc-title">Mandat de paiement</h1>
    <div class="doc-subtitle">EXERCICE BUDGÉTAIRE {{ $year }}</div>

    <table class="ref-banner" style="width:100%; border-collapse:collapse;">
        <tr>
            <td>
                <span class="ref-id">N° ORDONNANCEMENT : {{ $order->reference }}</span><br>
                <span class="ref-sub">Mandat : {{ $d['mandat_num'] }} — Liquidation : {{ $d['liquidation'] }} — Engagement : {{ $d['engagement'] }}</span>
            </td>
            <td class="right"><span class="badge {{ $statusBadge }}">{{ $statusLabel }}</span></td>
        </tr>
    </table>

    <div class="section">
        <div class="section-title">Identification</div>
        <div class="section-body">
            <table class="kv" style="width:100%;">
                <tr><td class="k" style="width:22%;">Structure bénéficiaire</td><td class="v">{{ $d['structure'] }}</td></tr>
                <tr><td class="k">Objet de la dépense</td><td class="v">{{ $d['objet'] }}</td></tr>
                <tr><td class="k">Bénéficiaire</td><td class="v">{{ $d['tiers'] }} @if ($d['tiers_code'])({{ $d['tiers_code'] }})@endif</td></tr>
                <tr><td class="k">Compte à créditer</td><td class="v">{{ $d['compte'] }}</td></tr>
                <tr><td class="k">Imputation budgétaire</td><td class="v">{{ $d['imputation'] }}</td></tr>
                <tr><td class="k">Type d'ordonnancement</td><td class="v">{{ $typeMap[$order->order_type] ?? $order->order_type }}</td></tr>
                <tr><td class="k">Statut</td><td class="v conform">{{ $statusText }}</td></tr>
            </table>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Décompte de l'ordre de paiement</div>
        <div class="section-body">
            <table class="data" style="width:100%;">
                <tr><td>Montant brut ordonnancé</td><td class="num">{{ Format::montant($order->gross_amount) }}</td></tr>
                @foreach ($order->withholdings as $w)
                    <tr><td>{{ $w->label ?? $w->code }} @if ($w->account_code)<span class="muted">({{ $w->account_code }})</span>@endif</td><td class="num">− {{ Format::montant($w->amount) }}</td></tr>
                @endforeach
                <tr class="total"><td>MONTANT NET À PAYER</td><td class="num">{{ Format::montant($order->net_amount) }}</td></tr>
            </table>
            <p class="muted" style="margin-top:6px; font-style:italic;">Arrêté à la somme de : {{ $d['montant_lettres'] }}.</p>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Signature &amp; délégation</div>
        <div class="section-body">
            <table class="kv" style="width:100%;">
                <tr><td class="k" style="width:22%;">Ordonnateur signataire</td><td class="v">{{ $d['signataire'] }}</td></tr>
                <tr><td class="k">Délégation</td><td class="v">{{ $d['delegation'] }}</td></tr>
                <tr><td class="k">Date de signature</td><td class="v">{{ $order->mandate?->signed_at ? Format::dateHeureFr($order->mandate->signed_at) : '—' }}</td></tr>
            </table>
        </div>
    </div>

    <table style="width:100%; border-collapse:collapse; margin-top:8px;">
        <tr>
            <td style="width:65%; vertical-align:top;">
                <div class="box-green">
                    Document officiel généré par GESBUDEP — Commission de la CEEAC.<br>
                    Empreinte : <strong>{{ $d['empreinte'] }}</strong><br>
                    Le présent mandat, une fois signé, est immuable et archivé dans la GED.
                </div>
            </td>
            <td style="width:35%; vertical-align:top; text-align:center;">
                @if ($d['qr'])<img src="{{ $d['qr'] }}" alt="QR" style="width:90px; height:90px;"><br>@endif
                <span class="muted" style="font-size:8px;">Vérification d'authenticité</span>
            </td>
        </tr>
    </table>
@endsection
