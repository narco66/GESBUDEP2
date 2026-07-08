<?php

namespace App\Http\Controllers;

use App\Models\PaymentOrder;
use App\Services\Expenditure\PaymentOrderDocumentService;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Http\Response;

class PaymentOrderMandateController extends Controller
{
    public function __invoke(PaymentOrder $order, PaymentOrderDocumentService $service): Response
    {
        $this->authorize('payment_orders.view');

        // Périmètre organisationnel (anti-IDOR) : un ordonnancement hors périmètre est inaccessible.
        $inScope = app(OrganizationScopeService::class)
            ->scopePaymentOrders(PaymentOrder::query())
            ->whereKey($order->getKey())
            ->exists();
        abort_unless($inScope, 404);

        // Édition provisoire (filigrane) tant que non signé/émis ; original scellé ou copie ensuite.
        $out = $service->download($order, auth()->user());

        return response($out['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$out['filename'].'"',
        ]);
    }
}
