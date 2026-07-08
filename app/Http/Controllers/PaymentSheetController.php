<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Expenditure\PaymentDocumentService;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Http\Response;

class PaymentSheetController extends Controller
{
    public function __invoke(Payment $payment, PaymentDocumentService $service): Response
    {
        $this->authorize('payments.view');

        // Périmètre organisationnel (anti-IDOR) : un paiement hors périmètre est inaccessible.
        $inScope = app(OrganizationScopeService::class)
            ->scopePayments(Payment::query())
            ->whereKey($payment->getKey())
            ->exists();
        abort_unless($inScope, 404);

        // Édition provisoire (filigrane) tant que non exécuté ; original scellé ou copie ensuite.
        $out = $service->download($payment, auth()->user());

        return response($out['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$out['filename'].'"',
        ]);
    }
}
