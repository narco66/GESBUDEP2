<?php

namespace App\Http\Controllers;

use App\Models\Liquidation;
use App\Services\Expenditure\LiquidationDocumentService;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Http\Response;

class LiquidationSheetController extends Controller
{
    public function __invoke(Liquidation $liquidation, LiquidationDocumentService $service): Response
    {
        $this->authorize('liquidations.print');

        // Périmètre organisationnel (anti-IDOR) : une liquidation hors périmètre est inaccessible.
        $inScope = app(OrganizationScopeService::class)
            ->scopeLiquidations(Liquidation::query())
            ->whereKey($liquidation->getKey())
            ->exists();
        abort_unless($inScope, 404);

        // Édition provisoire (filigrane) tant que non validée ; original scellé ou copie ensuite.
        $out = $service->download($liquidation, auth()->user());

        return response($out['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$out['filename'].'"',
        ]);
    }
}
