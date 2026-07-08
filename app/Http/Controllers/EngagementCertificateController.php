<?php

namespace App\Http\Controllers;

use App\Models\Commitment;
use App\Services\Expenditure\EngagementCertificateService;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Http\Response;

class EngagementCertificateController extends Controller
{
    public function __invoke(Commitment $commitment, EngagementCertificateService $service): Response
    {
        $this->authorize('commitments.print');

        // Périmètre organisationnel (anti-IDOR) : un engagement hors périmètre est inaccessible.
        $inScope = app(OrganizationScopeService::class)
            ->scopeCommitments(Commitment::query())
            ->whereKey($commitment->getKey())
            ->exists();
        abort_unless($inScope, 404);

        // Édition provisoire (filigrane) tant que non visé ; original scellé ou copie une fois visé.
        $out = $service->download($commitment, auth()->user());

        return response($out['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$out['filename'].'"',
        ]);
    }
}
