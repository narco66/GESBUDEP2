@extends('pdf.layouts.base')
@section('title', 'Fiche d\'expression de besoin '.$need->reference)

@php
    use App\Support\Format;
    $year = $need->exercise?->fiscal_year;
    $edit = Format::dateHeureFr($generatedAt);
    $fin = $d['fin'];
    $badgeClass = in_array($need->status, ['approved', 'transformed'])
        ? 'badge-ok'
        : (in_array($need->status, ['rejected', 'cancelled']) ? 'badge-danger' : 'badge-warn');
@endphp

@section('body')
    {{-- ============================ PAGE 1 — FICHE ============================ --}}
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-FICHE-EB-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '1 / 2',
    ], 'qr' => $d['qr']])

    <h1 class="doc-title">Expression de besoin</h1>
    <div class="doc-subtitle">EXERCICE BUDGÉTAIRE {{ $year }}</div>

    <table class="ref-banner" style="width:100%; border-collapse:collapse;">
        <tr>
            <td>
                <span class="ref-id">N° BESOIN : {{ $need->reference }}</span><br>
                <span class="ref-sub">Rattachement : {{ $d['pap_alignment'] }}</span>
            </td>
            <td class="right"><span class="badge {{ $badgeClass }}">{{ mb_strtoupper($d['statut_label']) }}</span></td>
        </tr>
    </table>

    <div class="section">
        <div class="section-title">Identification</div>
        <div class="section-body">
            <table style="width:100%; border-collapse:collapse;"><tr>
                <td style="width:50%; vertical-align:top; padding-right:10px;">
                    <table class="kv">
                        <tr><td class="k">Structure</td><td class="v">{{ $need->organizationUnit?->label ?? '—' }}</td></tr>
                        <tr><td class="k">Demandeur</td><td class="v">{{ $need->requester?->display_name ?? '—' }}</td></tr>
                        <tr><td class="k">Exercice</td><td class="v">{{ $year }}</td></tr>
                        <tr><td class="k">Date de création</td><td class="v">{{ Format::dateFr($need->created_at) }}</td></tr>
                    </table>
                </td>
                <td style="width:50%; vertical-align:top; padding-left:10px;">
                    <table class="kv">
                        <tr><td class="k">Type de besoin</td><td class="v">{{ $need->need_type ?: '—' }}</td></tr>
                        <tr><td class="k">Priorité</td><td class="v">{{ $need->priority ?: '—' }}</td></tr>
                        <tr><td class="k">Source de financement</td><td class="v">{{ $d['source'] }}</td></tr>
                        <tr><td class="k">Valideur</td><td class="v">{{ $need->validatedBy?->display_name ?? '—' }}</td></tr>
                    </table>
                </td>
            </tr></table>
            <table class="kv" style="margin-top:6px;">
                <tr><td class="k" style="width:15%;">Objet</td><td class="v">{{ $need->subject }}</td></tr>
                @if ($need->justification)
                    <tr><td class="k">Justification</td><td class="v muted">{{ $need->justification }}</td></tr>
                @endif
            </table>
        </div>
    </div>

    <table style="width:100%; border-collapse:collapse;"><tr>
        <td style="width:56%; vertical-align:top; padding-right:8px;">
            <div class="section">
                <div class="section-title">Imputation budgétaire</div>
                <div class="section-body">
                    <table class="kv">
                        @foreach ($d['imputation'] as $imp)
                            <tr><td class="k">{{ $imp['label'] }}</td><td class="v">{{ $imp['value'] }}</td></tr>
                        @endforeach
                        <tr><td class="k">Imputation d'en-tête</td><td class="v">{{ $need->budgetLine?->code ?? '—' }}</td></tr>
                    </table>
                </div>
            </div>
        </td>
        <td style="width:44%; vertical-align:top; padding-left:8px;">
            <div class="section">
                <div class="section-title">Rattachement PAP & résultats</div>
                <div class="section-body">
                    <table class="kv">
                        <tr><td class="k">Rattachement</td><td class="v">{{ $d['pap_alignment'] }}</td></tr>
                        <tr><td class="k">Activité PAP</td><td class="v">{{ $d['pap_activite'] }}</td></tr>
                        <tr><td class="k">Résultat / axe</td><td class="v">{{ $d['pap_resultat'] }}</td></tr>
                    </table>
                    @if (count($d['indicators']) > 0)
                        <div style="margin-top:6px;">
                            <span class="muted" style="font-size:8px; text-transform:uppercase;">Indicateurs</span>
                            <ul style="margin:2px 0 0; padding-left:14px;">
                                @foreach ($d['indicators'] as $ind)<li style="font-size:9px;">{{ $ind }}</li>@endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            </div>
        </td>
    </tr></table>

    <div class="section">
        <div class="section-title">Détail des lignes de besoin</div>
        <div class="section-body">
            <table class="data">
                <thead><tr>
                    <th style="width:34%;">Description</th><th style="width:10%;">Unité</th><th style="width:14%;">Imputation</th>
                    <th class="num" style="width:10%;">Qté</th><th class="num" style="width:16%;">Prix unitaire</th><th class="num" style="width:16%;">Montant</th>
                </tr></thead>
                <tbody>
                    @forelse ($need->lines as $line)
                        <tr>
                            <td>{{ $line->description }}</td>
                            <td>{{ $line->unit_of_measure ?: '—' }}</td>
                            <td>{{ $line->budgetLine?->code ?? $need->budgetLine?->code ?? '—' }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format((float) $line->quantity, 2, ',', ' '), '0'), ',') }}</td>
                            <td class="num">{{ Format::money($line->unit_price) }}</td>
                            <td class="num">{{ Format::money($line->estimated_amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted center">Aucune ligne détaillée.</td></tr>
                    @endforelse
                    <tr class="total"><td colspan="5" class="right">Total estimé</td><td class="num">{{ Format::money($fin['total']) }} {{ $d['currency'] }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <table class="fin" style="margin-bottom:10px;"><tr>
        <td><span class="fin-lbl">Montant total estimé</span><span class="fin-val">{{ Format::money($fin['total']) }}</span></td>
        <td><span class="fin-lbl">Dont PAP</span><span class="fin-val">{{ Format::money($fin['pap']) }}</span></td>
        <td><span class="fin-lbl">Dont hors-PAP</span><span class="fin-val">{{ Format::money($fin['hors_pap']) }}</span></td>
    </tr></table>

    <div class="box-green">
        Montant total estimé : <strong>{{ Format::money($fin['total']) }} {{ $d['currency'] }}</strong> ({{ $d['montant_lettres'] }}).
        Le présent document reflète l'état du besoin dans GESBUDEP à la date d'édition ; seule la version électronique vérifiable fait foi.
    </div>

    <div class="page-break"></div>

    {{-- ============================ PAGE 2 — ANNEXE ============================ --}}
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-ANNEXE-EB-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '2 / 2',
    ]])

    <h1 class="doc-title">Annexe — Circuit & traçabilité</h1>
    <div class="doc-subtitle">Référence : {{ $need->reference }}</div>

    <div class="section">
        <div class="section-title">Circuit de validation (historique des statuts)</div>
        <div class="section-body">
            <table class="data">
                <thead><tr><th style="width:6%;">#</th><th style="width:26%;">Transition</th><th style="width:26%;">Acteur</th><th style="width:20%;">Date / heure</th><th>Motif</th></tr></thead>
                <tbody>
                    @forelse ($d['history'] as $h)
                        <tr>
                            <td>{{ $h['n'] }}</td>
                            <td>{{ $h['from'] }} → {{ $h['to'] }}</td>
                            <td>{{ $h['actor'] }}</td>
                            <td>{{ $h['date'] }}</td>
                            <td class="muted">{{ $h['reason'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted center">Aucune transition enregistrée.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Pièces justificatives (GED)</div>
        <div class="section-body">
            <table class="data">
                <thead><tr><th style="width:40%;">Document</th><th style="width:24%;">Catégorie</th><th style="width:10%;">Version</th><th style="width:12%;">Taille</th><th>Ajouté le</th></tr></thead>
                <tbody>
                    @forelse ($d['documents'] as $doc)
                        <tr>
                            <td>{{ $doc['name'] }}</td>
                            <td>{{ $doc['category'] }}</td>
                            <td>{{ $doc['version'] }}</td>
                            <td>{{ $doc['size'] }}</td>
                            <td>{{ $doc['date'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted center">Aucune pièce enregistrée dans la GED.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Traçabilité et vérification</div>
        <div class="section-body">
            <table style="width:100%; border-collapse:collapse;"><tr>
                @if ($d['qr'])<td style="width:90px; vertical-align:top;"><img src="{{ $d['qr'] }}" style="width:80px; height:80px;" alt="QR"></td>@endif
                <td style="vertical-align:top; padding-left:10px;">
                    <table class="kv">
                        <tr><td class="k" style="width:32%;">Identifiant unique</td><td class="v">{{ $need->reference }}</td></tr>
                        <tr><td class="k">Empreinte de vérification</td><td class="v">{{ $d['empreinte'] }}</td></tr>
                        <tr><td class="k">Système émetteur</td><td class="v">GESBUDEP — Commission de la CEEAC</td></tr>
                        <tr><td class="k">Règle de validité</td><td class="v">Seule la version électronique vérifiable fait foi</td></tr>
                    </table>
                </td>
            </tr></table>
        </div>
    </div>
@endsection
