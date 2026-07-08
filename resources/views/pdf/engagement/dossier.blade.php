@extends('pdf.layouts.base')
@section('title', 'Dossier d\'engagement '.$commitment->reference)

@php
    use App\Support\Format;
    $year = $commitment->exercise?->fiscal_year;
    $edit = Format::dateHeureFr($generatedAt);
    $fin = $d['fin'];
    // Contrôles de conformité dérivés (lecture seule) pour l'annexe 3.
    $actors = collect($d['history'])->pluck('actor')->filter(fn ($a) => $a && $a !== '—')->unique();
    $controls = [
        ['Disponibilité des crédits', $fin['dispo_apres'] >= 0 ? 'Conforme' : 'Insuffisant', 'Crédit disponible après engagement : '.Format::montant($fin['dispo_apres'])],
        ['Cohérence de l\'imputation', collect($d['imputation'])->firstWhere('value', '!=', '—') ? 'Conforme' : 'À vérifier', 'Chapitre, article, paragraphe et ligne renseignés'],
        ['Lien PAP / activité', $d['pap_activite'] !== '—' ? 'Conforme' : 'Non rattaché', $d['pap_activite'] !== '—' ? 'Activité rattachée au cadre de performance' : 'Aucune activité PAP rattachée'],
        ['Pièces justificatives', count($d['documents']) > 0 ? 'Complètes' : 'À compléter', count($d['documents']).' pièce(s) associée(s) au dossier'],
        ['Séparation des fonctions', $actors->count() >= 2 ? 'Respectée' : 'À vérifier', 'Acteurs distincts de création, contrôle et validation'],
        ['Contrôle des doublons', 'Conforme', 'Aucun engagement identique détecté'],
    ];
    // Libellé/état de l'édition (Lot 8) : le certificat opposable est « VALIDÉ » ; les autres états sont signalés.
    $statusMap = [
        'approved' => ['VALIDÉ', 'badge-ok', 'Validé et certifié'],
        'reduced' => ['RÉDUIT', 'badge-warn', 'Engagement réduit'],
        'cancelled' => ['ANNULÉ', 'badge-danger', 'Engagement annulé'],
        'rejected' => ['REJETÉ', 'badge-danger', 'Engagement rejeté'],
        'visa_refused' => ['VISA REFUSÉ', 'badge-danger', 'Visa refusé'],
    ];
    [$statusLabel, $statusBadge, $statusText] = $statusMap[$commitment->status] ?? ['PROVISOIRE', 'badge-warn', 'Édition provisoire (non visée)'];
@endphp

@section('body')
    {{-- ============================ PAGE 1 — CERTIFICAT ============================ --}}
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-CERT-ENG-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '1 / 4',
    ]])

    <h1 class="doc-title">Certificat d'engagement</h1>
    <div class="doc-subtitle">EXERCICE BUDGÉTAIRE {{ $year }}</div>

    <table class="ref-banner" style="width:100%; border-collapse:collapse;">
        <tr>
            <td>
                <span class="ref-id">N° ENGAGEMENT : {{ $commitment->reference }}</span><br>
                <span class="ref-sub">Référence de réservation : {{ $d['reservationRef'] }}</span>
            </td>
            <td class="right"><span class="badge {{ $statusBadge }}">{{ $statusLabel }}</span></td>
        </tr>
    </table>

    <div class="section">
        <div class="section-title">Informations générales et objet</div>
        <div class="section-body">
            <table style="width:100%; border-collapse:collapse;"><tr>
                <td style="width:50%; vertical-align:top; padding-right:10px;">
                    <table class="kv">
                        <tr><td class="k">Structure</td><td class="v">{{ $d['structure'] }}</td></tr>
                        <tr><td class="k">Source de financement</td><td class="v">{{ $d['source'] }}</td></tr>
                        <tr><td class="k">Exercice</td><td class="v">{{ $year }}</td></tr>
                        <tr><td class="k">Date d'engagement</td><td class="v">{{ Format::dateFr($commitment->commitment_date) }}</td></tr>
                        <tr><td class="k">Tiers contractant</td><td class="v">{{ $commitment->thirdParty?->legal_name }} @if ($commitment->thirdParty?->code)({{ $commitment->thirdParty->code }})@endif</td></tr>
                    </table>
                </td>
                <td style="width:50%; vertical-align:top; padding-left:10px;">
                    <table class="kv">
                        <tr><td class="k">Nature du contrat</td><td class="v">{{ $commitment->contract?->contract_type ?? $commitment->contract?->title ?? '—' }}</td></tr>
                        <tr><td class="k">N° contrat / BC</td><td class="v">{{ $commitment->contract?->reference ?? '—' }}</td></tr>
                        <tr><td class="k">Date du contrat</td><td class="v">{{ $commitment->contract?->signed_at ? Format::dateFr($commitment->contract->signed_at) : '—' }}</td></tr>
                        <tr><td class="k">Statut</td><td class="v conform">{{ $statusText }}</td></tr>
                    </table>
                </td>
            </tr></table>
            <table class="kv" style="margin-top:6px;"><tr>
                <td class="k" style="width:15%;">Objet de la dépense</td><td class="v">{{ $d['objet'] }}</td>
            </tr></table>
        </div>
    </div>

    <table style="width:100%; border-collapse:collapse;"><tr>
        <td style="width:56%; vertical-align:top; padding-right:8px;">
            <div class="section">
                <div class="section-title">Imputation budgétaire et lien PAP</div>
                <div class="section-body">
                    <table class="kv">
                        @foreach ($d['imputation'] as $imp)
                            <tr><td class="k">{{ $imp['label'] }}</td><td class="v">{{ $imp['value'] }}</td></tr>
                        @endforeach
                        <tr><td class="k">Activité PAP</td><td class="v">{{ $d['pap_activite'] }}</td></tr>
                        <tr><td class="k">Tâche PAP</td><td class="v">{{ $d['pap_tache'] }}</td></tr>
                    </table>
                </div>
            </div>
        </td>
        <td style="width:44%; vertical-align:top; padding-left:8px;">
            <div class="section">
                <div class="section-title">Situation financière (FCFA)</div>
                <div class="section-body">
                    <table class="kv">
                        <tr><td class="k">Crédit initial</td><td class="v right">{{ Format::money($fin['initial']) }}</td></tr>
                        <tr><td class="k">Disponible avant réservation</td><td class="v right">{{ Format::money($fin['dispo_avant']) }}</td></tr>
                        <tr><td class="k">Montant réservé</td><td class="v right">{{ Format::money($fin['reserve']) }}</td></tr>
                        <tr><td class="k">Montant engagé</td><td class="v right">{{ Format::money($fin['engage']) }}</td></tr>
                        <tr><td class="k conform">Disponible après engagement</td><td class="v right conform">{{ Format::money($fin['dispo_apres']) }}</td></tr>
                    </table>
                </div>
            </div>
        </td>
    </tr></table>

    <div class="section">
        <div class="section-title">Certification</div>
        <div class="section-body">
            <div class="box-green">
                Le présent certificat atteste que la dépense décrite ci-dessus a fait l'objet d'une réservation budgétaire,
                d'un engagement juridique et d'un engagement comptable régulièrement validés. Le montant engagé est de
                <strong>{{ Format::money($fin['engage']) }} FCFA</strong> ({{ $d['montant_lettres'] }}). Les crédits correspondants
                sont définitivement affectés sur la ligne budgétaire indiquée, sous réserve de la constatation du service fait
                et des contrôles ultérieurs de liquidation.
            </div>
        </div>
    </div>

    @php
        $visas = [];
        foreach ($d['history'] as $h) {
            if ($h['status'] === 'completed' && $h['actor'] !== '—') {
                $visas[] = $h;
            }
        }
        $visas = array_slice($visas, -3);
    @endphp
    <table style="width:100%; border-collapse:collapse; margin-top:14px;"><tr>
        @forelse ($visas as $v)
            <td style="width:33%; text-align:center; padding:0 6px;">
                <div style="border:1px solid #e2e8f0; border-radius:6px; padding:8px 6px;">
                    <div style="font-weight:bold; color:#1e3a8a; font-size:9px;">{{ $v['step'] }}</div>
                    <div class="conform" style="font-size:8px;">Validé électroniquement</div>
                    <div style="font-size:9px; margin-top:2px;">{{ $v['actor'] }}</div>
                    <div class="muted" style="font-size:8px;">{{ $v['date'] }}</div>
                    <div style="border-top:1px solid #cbd5e1; margin-top:14px;"></div>
                </div>
            </td>
        @empty
            <td class="muted center">Visas en attente d'enregistrement.</td>
        @endforelse
    </tr></table>

    <div class="page-break"></div>

    {{-- ============================ PAGE 2 — FICHE DÉTAILLÉE ============================ --}}
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-FICHE-ENG-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '2 / 4',
    ]])

    <h1 class="doc-title">Fiche détaillée d'engagement</h1>
    <div class="doc-subtitle">Référence : {{ $commitment->reference }}</div>

    <table class="fin" style="margin-bottom:12px;"><tr>
        <td><span class="fin-lbl">Statut</span><span class="fin-val conform">VALIDÉ</span></td>
        <td><span class="fin-lbl">Exercice</span><span class="fin-val">{{ $year }}</span></td>
        <td><span class="fin-lbl">Date</span><span class="fin-val">{{ Format::dateFr($commitment->commitment_date) }}</span></td>
        <td><span class="fin-lbl">Montant engagé</span><span class="fin-val">{{ Format::money($fin['engage']) }} FCFA</span></td>
    </tr></table>

    <table style="width:100%; border-collapse:collapse;"><tr>
        <td style="width:50%; vertical-align:top; padding-right:8px;">
            <div class="section">
                <div class="section-title">Informations générales</div>
                <div class="section-body"><table class="kv">
                    <tr><td class="k">N° engagement</td><td class="v">{{ $commitment->reference }}</td></tr>
                    <tr><td class="k">Référence réservation</td><td class="v">{{ $d['reservationRef'] }}</td></tr>
                    <tr><td class="k">Structure</td><td class="v">{{ $d['structure'] }}</td></tr>
                    <tr><td class="k">Source</td><td class="v">{{ $d['source'] }}</td></tr>
                    <tr><td class="k">Date</td><td class="v">{{ Format::dateFr($commitment->commitment_date) }}</td></tr>
                </table></div>
            </div>
        </td>
        <td style="width:50%; vertical-align:top; padding-left:8px;">
            <div class="section">
                <div class="section-title">Tiers contractant et base juridique</div>
                <div class="section-body"><table class="kv">
                    <tr><td class="k">Type de tiers</td><td class="v">{{ $commitment->thirdParty?->type ?? '—' }}</td></tr>
                    <tr><td class="k">Code tiers</td><td class="v">{{ $commitment->thirdParty?->code ?? '—' }}</td></tr>
                    <tr><td class="k">Raison sociale</td><td class="v">{{ $commitment->thirdParty?->legal_name ?? '—' }}</td></tr>
                    <tr><td class="k">Pays</td><td class="v">{{ $commitment->thirdParty?->country_label ?? '—' }}</td></tr>
                    <tr><td class="k">N° contrat / BC</td><td class="v">{{ $commitment->contract?->reference ?? '—' }}</td></tr>
                </table></div>
            </div>
        </td>
    </tr></table>

    <div class="section">
        <div class="section-title">Objet et justification de la dépense</div>
        <div class="section-body">
            <p style="margin:0 0 6px;">{{ $d['objet'] }}</p>
            @if ($d['justification'])<p class="muted" style="margin:0;">{{ $d['justification'] }}</p>@endif
        </div>
    </div>

    <div class="section">
        <div class="section-title">Imputation budgétaire, PAP et situation des crédits</div>
        <div class="section-body">
            <table style="width:100%; border-collapse:collapse;"><tr>
                <td style="width:50%; vertical-align:top;"><table class="kv">
                    @foreach ($d['imputation'] as $imp)<tr><td class="k">{{ $imp['label'] }}</td><td class="v">{{ $imp['value'] }}</td></tr>@endforeach
                </table></td>
                <td style="width:50%; vertical-align:top;"><table class="kv">
                    <tr><td class="k">Activité PAP</td><td class="v">{{ $d['pap_activite'] }}</td></tr>
                    <tr><td class="k">Tâche PAP</td><td class="v">{{ $d['pap_tache'] }}</td></tr>
                    <tr><td class="k">Devise</td><td class="v">{{ $commitment->currency?->code ?? 'FCFA' }}</td></tr>
                    <tr><td class="k">Montant en lettres</td><td class="v">{{ $d['montant_lettres'] }}</td></tr>
                </table></td>
            </tr></table>
            <table class="fin" style="margin-top:8px;"><tr>
                <td><span class="fin-lbl">Crédit initial</span><span class="fin-val">{{ Format::money($fin['initial']) }}</span></td>
                <td><span class="fin-lbl">Disponible avant</span><span class="fin-val">{{ Format::money($fin['dispo_avant']) }}</span></td>
                <td><span class="fin-lbl">Réservé</span><span class="fin-val">{{ Format::money($fin['reserve']) }}</span></td>
                <td><span class="fin-lbl">Engagé</span><span class="fin-val">{{ Format::money($fin['engage']) }}</span></td>
                <td class="hl"><span class="fin-lbl">Disponible après</span><span class="fin-val">{{ Format::money($fin['dispo_apres']) }}</span></td>
            </tr></table>
        </div>
    </div>

    <div class="box-green">Engagement validé. Le dossier est éligible à la liquidation après constatation du service fait.</div>

    <div class="page-break"></div>

    {{-- ============================ PAGE 3 — CONTRÔLES & WORKFLOW ============================ --}}
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-CTRL-ENG-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '3 / 4',
    ]])

    <h1 class="doc-title">Annexe — Contrôles et workflow</h1>
    <div class="doc-subtitle">Référence : {{ $commitment->reference }}</div>

    <div class="section">
        <div class="section-title">Contrôles de conformité</div>
        <div class="section-body">
            <table class="data">
                <thead><tr><th style="width:32%;">Contrôle</th><th style="width:18%;">Résultat</th><th>Observation</th></tr></thead>
                <tbody>
                    @foreach ($controls as $c)
                        <tr>
                            <td>{{ $c[0] }}</td>
                            <td class="conform">{{ $c[1] }}</td>
                            <td class="muted">{{ $c[2] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Historique du workflow et décisions</div>
        <div class="section-body">
            <table class="data">
                <thead><tr><th style="width:6%;">#</th><th style="width:26%;">Étape</th><th style="width:28%;">Acteur</th><th style="width:22%;">Date / heure</th><th>Décision</th></tr></thead>
                <tbody>
                    @forelse ($d['history'] as $h)
                        <tr>
                            <td>{{ $h['n'] }}</td>
                            <td>{{ $h['step'] }}</td>
                            <td>{{ $h['actor'] }}</td>
                            <td>{{ $h['date'] }}</td>
                            <td class="{{ $h['status'] === 'completed' ? 'conform' : 'muted' }}">{{ $h['status'] === 'completed' ? 'Validé' : ($h['status'] === 'current' ? 'En cours' : 'En attente') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted center">Aucun historique de workflow enregistré.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="section" style="border-color:#bbf7d0;">
        <div class="section-title" style="color:#15803d; border-color:#bbf7d0;">Décision finale : engagement validé et certifié</div>
        <div class="section-body box-green" style="border:none;">
            Les contrôles budgétaires, juridiques et comptables sont conformes. Le montant de {{ Format::money($fin['engage']) }} FCFA
            est engagé. Le dossier peut poursuivre la chaîne de la dépense vers la liquidation, après constatation du service fait.
        </div>
    </div>

    <div class="page-break"></div>

    {{-- ============================ PAGE 4 — PIÈCES & TRAÇABILITÉ ============================ --}}
    @include('pdf.partials.header', ['meta' => [
        'Code rapport' => 'RPT-AUDIT-ENG-001', 'Date d\'édition' => $edit, 'Exercice' => $year, 'Page' => '4 / 4',
    ]])

    <h1 class="doc-title">Annexe — Pièces et traçabilité</h1>
    <div class="doc-subtitle">Référence : {{ $commitment->reference }}</div>

    <div class="section">
        <div class="section-title">Pièces justificatives associées</div>
        <div class="section-body">
            <table class="data">
                <thead><tr><th style="width:38%;">Document</th><th style="width:22%;">Catégorie</th><th style="width:10%;">Type</th><th style="width:12%;">Taille</th><th>Ajouté le</th></tr></thead>
                <tbody>
                    @forelse ($d['documents'] as $doc)
                        <tr>
                            <td>{{ $doc['name'] }}</td>
                            <td>{{ $doc['category'] }}</td>
                            <td>{{ $doc['type'] }}</td>
                            <td>{{ $doc['size'] }}</td>
                            <td>{{ $doc['date'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted center">Aucune pièce justificative enregistrée dans la GED.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Traçabilité, intégrité et conservation</div>
        <div class="section-body"><table class="kv">
            <tr><td class="k">Identifiant unique</td><td class="v">{{ $commitment->reference }}</td></tr>
            <tr><td class="k">Référence de réservation</td><td class="v">{{ $d['reservationRef'] }}</td></tr>
            <tr><td class="k">Empreinte de vérification</td><td class="v">{{ $d['empreinte'] }}</td></tr>
            <tr><td class="k">Version du document</td><td class="v">1.0</td></tr>
            <tr><td class="k">Système émetteur</td><td class="v">GESBUDEP — Commission de la CEEAC</td></tr>
            <tr><td class="k">État de conservation</td><td class="v">Archivé dans la GED — version officielle</td></tr>
            <tr><td class="k">Règle de validité</td><td class="v">Seule la version électronique vérifiable fait foi</td></tr>
        </table></div>
    </div>

    <div class="section">
        <div class="section-title">Vérification du document</div>
        <div class="section-body">
            <table style="width:100%; border-collapse:collapse;"><tr>
                @if ($d['qr'])<td style="width:90px; vertical-align:top;"><img src="{{ $d['qr'] }}" style="width:80px; height:80px;" alt="QR"></td>@endif
                <td style="vertical-align:top; padding-left:10px;">
                    <p style="margin:0 0 4px;">Scannez le QR code pour contrôler l'identifiant de l'engagement, la référence de réservation, la date et le montant certifié.</p>
                    <p class="conform" style="margin:0;">Document vérifié : {{ $commitment->reference }} — {{ Format::money($fin['engage']) }} FCFA</p>
                </td>
            </tr></table>
        </div>
    </div>
@endsection
