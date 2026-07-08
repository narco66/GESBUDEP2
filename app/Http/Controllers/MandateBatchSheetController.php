<?php

namespace App\Http\Controllers;

use App\Models\MandateBatch;
use App\Services\Expenditure\MandateBatchDocumentService;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Http\Response;

class MandateBatchSheetController extends Controller
{
    public function __invoke(MandateBatch $batch, MandateBatchDocumentService $service): Response
    {
        $this->authorize('payment_orders.view');

        // Périmètre organisationnel (anti-IDOR) : un bordereau est accessible si au moins une de ses
        // lignes relève du périmètre de l'utilisateur.
        $scope = app(OrganizationScopeService::class);
        $ids = $scope->organizationUnitIdsFor();
        if ($ids !== null) {
            $accessible = MandateBatch::query()
                ->whereKey($batch->getKey())
                ->whereHas('items.paymentOrder', fn ($q) => $scope->scopePaymentOrders($q))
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
