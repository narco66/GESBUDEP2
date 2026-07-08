@extends('pdf.layouts.base')
@section('title', 'Fiche de paiement '.$payment->reference)

@php
    use App\Support\Format;
    $year = $payment->exercise?->fiscal_year;
    $edit = Format::dateHeureFr($generatedAt);
    $statusMap = [
        'executed' => ['EXÉCUTÉ', 'badge-ok', 'Paiement exécuté'],
        'partially_executed' => ['PARTIELLEMENT EXÉCUTÉ', 'badge-warn', 'Partiellement exécuté'],
        'reconciled' => ['RAPPROCHÉ', 'badge-ok', 'Rapproché avec le relevé bancaire'],
        'accounted' => ['COMPTABILISÉ', 'badge-ok', 'Comptabilisé'],
        'paid' => ['PAYÉ', 'badge-ok', 'Payé'],
        'fully_paid' => ['TOTALEMENT PAYÉ', 'badge-ok', 'Totalement payé'],
        'rejected' => ['REJETÉ', 'badge-danger', 'Rejeté'],
        'rejected_by_bank' => ['REJETÉ (BANQUE)', 'badge-danger', 'Rejeté par la banque'],
        'cancelled' => ['ANNULÉ', 'badge-danger', 'Annulé'],
        'suspended' => ['SUSPENDU', 'badge-warn', 'Suspendu'],
        'scheduled' => ['PROGRAMMÉ', 'badge-warn', 'Programmé'],
    ];
    [$statusLabel, $statusBadge, $statusText] = $statusMap[$payment->status] ?? ['PROVISOIRE', 'badge-warn', 'Édition provisoire (non exécuté)'];
    $typeMap = ['total' => 'Total', 'partial' => 'Partiel', 'definitive' => 'Définitif', 'balance' => 'Solde', 'advance' => 'Avance', 'withholding' => 'Retenue', 'reversal' => 'Reversement', 'regularization' => 'Régularisation', 'collective' => 'Collectif'];
    $methodMap = ['transfer' => 'Virement', 'wire' => 'Transfert', 'check' => 'Chèque', 'cash' => 'Espèces', 'electronic' => 'Électronique', 'compensation' => 'Compensation', 'mobile' => 'Mobile'];
@endphp

@section('body')
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-PAIEMENT-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '1 / 1',
    ]])

    <h1 class="doc-title">Fiche de paiement</h1>
    <div class="doc-subtitle">EXERCICE BUDGÉTAIRE {{ $year }}</div>

    <table class="ref-banner" style="width:100%; border-collapse:collapse;">
        <tr>
            <td>
                <span class="ref-id">N° PAIEMENT : {{ $payment->reference }}</span><br>
                <span class="ref-sub">Ordonnancement : {{ $d['ordonnancement'] }} — Mandat : {{ $d['mandat'] }} — Liquidation : {{ $d['liquidation'] }}</span>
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
                <tr><td class="k">Compte crédité</td><td class="v">{{ $d['compte'] }} @if ($d['banque'] !== '—')— {{ $d['banque'] }}@endif</td></tr>
                <tr><td class="k">Compte payeur</td><td class="v">{{ $d['compte_payeur'] }}</td></tr>
                <tr><td class="k">Imputation budgétaire</td><td class="v">{{ $d['imputation'] }}</td></tr>
                <tr><td class="k">Type / Mode</td><td class="v">{{ $typeMap[$payment->payment_type] ?? $payment->payment_type }} — {{ $methodMap[$payment->payment_method] ?? $payment->payment_method }}</td></tr>
                <tr><td class="k">Statut</td><td class="v conform">{{ $statusText }}</td></tr>
            </table>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Décompte du règlement</div>
        <div class="section-body">
            <table class="data" style="width:100%;">
                <tr><td>Montant brut</td><td class="num">{{ Format::montant($payment->gross_amount ?? $payment->amount) }}</td></tr>
                @foreach ($payment->withholdings as $w)
                    <tr><td>{{ $w->label ?? $w->code }} @if ($w->account_code)<span class="muted">({{ $w->account_code }})</span>@endif</td><td class="num">− {{ Format::montant($w->amount) }}</td></tr>
                @endforeach
                <tr class="total"><td>MONTANT NET PAYÉ</td><td class="num">{{ Format::montant($payment->amount) }}</td></tr>
            </table>
            <p class="muted" style="margin-top:6px; font-style:italic;">Arrêté à la somme de : {{ $d['montant_lettres'] }}.</p>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Exécution bancaire</div>
        <div class="section-body">
            <table class="kv" style="width:100%;">
                <tr><td class="k" style="width:22%;">Référence bancaire</td><td class="v">{{ $payment->bank_reference ?? '—' }}</td></tr>
                <tr><td class="k">Date de paiement</td><td class="v">{{ $payment->payment_date ? Format::dateFr($payment->payment_date) : '—' }}</td></tr>
                <tr><td class="k">Date de valeur</td><td class="v">{{ $payment->value_date ? Format::dateFr($payment->value_date) : '—' }}</td></tr>
                <tr><td class="k">Exécuté le</td><td class="v">{{ $payment->executed_at ? Format::dateHeureFr($payment->executed_at) : '—' }}</td></tr>
            </table>
        </div>
    </div>

    <table style="width:100%; border-collapse:collapse; margin-top:8px;">
        <tr>
            <td style="width:65%; vertical-align:top;">
                <div class="box-green">
                    Document officiel généré par GESBUDEP — Commission de la CEEAC.<br>
                    Empreinte : <strong>{{ $d['empreinte'] }}</strong><br>
                    La présente fiche, une fois le paiement exécuté, est immuable et archivée dans la GED.
                </div>
            </td>
            <td style="width:35%; vertical-align:top; text-align:center;">
                @if ($d['qr'])<img src="{{ $d['qr'] }}" alt="QR" style="width:90px; height:90px;"><br>@endif
                <span class="muted" style="font-size:8px;">Vérification d'authenticité</span>
            </td>
        </tr>
    </table>
@endsection
