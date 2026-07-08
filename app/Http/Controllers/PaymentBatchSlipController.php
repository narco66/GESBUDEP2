<?php

namespace App\Http\Controllers;

use App\Models\PaymentBatch;
use App\Services\Expenditure\PaymentBatchDocumentService;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Http\Response;

class PaymentBatchSlipController extends Controller
{
    public function __invoke(PaymentBatch $batch, PaymentBatchDocumentService $service): Response
    {
        $this->authorize('payments.view');

        // Périmètre organisationnel (anti-IDOR) : le lot est accessible si au moins un de ses paiements
        // relève du périmètre de l'utilisateur.
        $scope = app(OrganizationScopeService::class);
        if ($scope->organizationUnitIdsFor() !== null) {
            $accessible = PaymentBatch::query()
                ->whereKey($batch->getKey())
                ->whereHas('items.payment', fn ($q) => $scope->scopePayments($q))
                ->exists();
            abort_unless($accessible, 404);
        }

        $out = $service->download($batch, auth()->user());

        return response($out['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$out['filename'].'"',
        ]);
    }
}
