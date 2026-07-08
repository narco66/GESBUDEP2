<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Certificat d'engagement {{ $commitment->reference }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; }
        .header { text-align: center; margin-bottom: 24px; border-bottom: 2px solid #001529; padding-bottom: 12px; }
        .header h1 { font-size: 16px; margin: 0; color: #001529; }
        .header p { margin: 4px 0; font-size: 10px; color: #64748b; }
        table { width: 100%; border-collapse: collapse; margin: 16px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #f1f5f9; font-weight: bold; }
        .amount { text-align: right; font-weight: bold; }
        .footer { margin-top: 40px; font-size: 9px; color: #94a3b8; text-align: center; }
        .stamp { margin-top: 48px; }
        .stamp td { border: none; width: 50%; vertical-align: top; }
    </style>
</head>
<body>
    <div class="header">
        <h1>COMMISSION DE LA CEEAC</h1>
        <p>GESBUDEP — Certificat d'engagement budgétaire</p>
        <p>Exercice {{ $commitment->exercise?->fiscal_year }} · {{ $commitment->reference }}</p>
    </div>

    <p>Le présent certificat atteste que l'engagement ci-dessous a été dûment réservé et visé conformément à la réglementation financière en vigueur.</p>

    <table>
        <tr><th>Référence engagement</th><td>{{ $commitment->reference }}</td><th>Date</th><td>{{ $commitment->commitment_date?->format('d/m/Y') }}</td></tr>
        <tr><th>Besoin origine</th><td colspan="3">{{ $commitment->need?->reference }} — {{ $commitment->need?->subject }}</td></tr>
        <tr><th>Tiers bénéficiaire</th><td colspan="3">{{ $commitment->thirdParty?->legal_name }} ({{ $commitment->thirdParty?->code }})</td></tr>
        <tr><th>Montant total engagé</th><td colspan="3" class="amount">{{ number_format((float) $commitment->total_amount, 0, ',', ' ') }} {{ $commitment->currency?->code ?? 'XAF' }}</td></tr>
    </table>

    <table>
        <thead>
            <tr><th>Ligne budgétaire</th><th>Description</th><th class="amount">Montant</th></tr>
        </thead>
        <tbody>
            @foreach ($commitment->lines as $line)
                <tr>
                    <td>{{ $line->budgetLine?->code ?? '—' }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="amount">{{ number_format((float) $line->amount, 0, ',', ' ') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="stamp">
        <tr>
            <td>
                <p><strong>Le gestionnaire de crédits</strong></p>
                <p style="margin-top: 48px;">Signature et cachet</p>
            </td>
            <td>
                <p><strong>Le contrôleur financier</strong></p>
                <p style="margin-top: 48px;">Visa et date</p>
            </td>
        </tr>
    </table>

    <div class="footer">
        Document généré le {{ $generatedAt->format('d/m/Y à H:i') }} — GESBUDEP · CEEAC
    </div>
</body>
</html>
