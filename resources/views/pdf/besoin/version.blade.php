@extends('pdf.layouts.base')
@section('title', $version->version_label)

@php use App\Support\Format; @endphp

@section('body')
    @include('pdf.partials.header', ['meta' => array_filter([
        'Expression de besoins' => $version->need?->reference,
        'Version' => $version->version_label,
        'Statut figé' => $version->snapshot_status,
        'Date d\'édition' => Format::dateHeureFr($generatedAt),
        'Empreinte' => $version->sha256 ? substr($version->sha256, 0, 16) : null,
    ]), 'qr' => $qr ?? null])

    <h1 class="doc-title">Expression de besoins — {{ $version->version_label }}</h1>
    <div class="doc-subtitle">{{ $version->subject }}</div>

    <table style="width:100%; border-collapse:collapse; margin-bottom:12px; font-size:9px;">
        <tr><td class="muted" style="width:30%;">Type</td><td>{{ $version->need_type }}</td><td class="muted" style="width:20%;">Priorité</td><td>{{ $version->priority }}</td></tr>
        <tr><td class="muted">Bénéficiaire</td><td>{{ $version->beneficiary ?: '—' }}</td><td class="muted">Date souhaitée</td><td>{{ optional($version->desired_date)->format('d/m/Y') ?: '—' }}</td></tr>
        <tr><td class="muted">Rattachement PAP</td><td colspan="3">{{ $version->pap_status ?: '—' }}</td></tr>
        <tr><td class="muted">Justification</td><td colspan="3">{{ $version->justification ?: '—' }}</td></tr>
    </table>

    <table class="data">
        <thead>
            <tr><th>Désignation</th><th class="num">Quantité</th><th class="num">Coût unitaire</th><th class="num">Montant</th></tr>
        </thead>
        <tbody>
            @forelse ($version->lines as $line)
                <tr>
                    <td>{{ $line->description }}</td>
                    <td class="num">{{ (float) $line->quantity }}</td>
                    <td class="num">{{ Format::money((float) $line->unit_price) }}</td>
                    <td class="num">{{ Format::money((float) $line->amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted center" style="padding:14px;">Aucune ligne.</td></tr>
            @endforelse
            <tr class="total"><td colspan="3">TOTAL</td><td class="num">{{ Format::money((float) $version->estimated_amount) }}</td></tr>
        </tbody>
    </table>

    <p class="muted" style="font-size:8px; margin-top:14px;">
        Version figée — document immuable archivé dans la GED (empreinte SHA-256). Généré le {{ Format::dateHeureFr($generatedAt) }}.
    </p>
@endsection
