<?php

namespace App\Http\Controllers;

use App\Models\ThirdParty;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export CSV du référentiel des tiers (Lot 9) : annuaire filtrable (code, dénomination, type, pays,
 * identifiant fiscal, statut, risque). Réservé aux titulaires de tiers.export.
 */
class ThirdPartyExportController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        $this->authorize('tiers.export');

        $filename = 'tiers-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM UTF-8 (Excel)
            fputcsv($out, ['Code', 'Dénomination', 'Type', 'Pays', 'Identifiant fiscal', 'Statut', 'Risque', 'Comptes', 'Documents'], ';');

            ThirdParty::query()
                ->withCount(['bankAccounts', 'documents'])
                ->orderBy('code')
                ->chunk(500, function ($tiers) use ($out) {
                    foreach ($tiers as $tp) {
                        fputcsv($out, [
                            $tp->code, $tp->displayName(), $tp->type,
                            $tp->country_label ?? $tp->country_code, $tp->tax_id,
                            $tp->statusEnum()?->label() ?? $tp->status, $tp->risk_level,
                            $tp->bank_accounts_count, $tp->documents_count,
                        ], ';');
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
