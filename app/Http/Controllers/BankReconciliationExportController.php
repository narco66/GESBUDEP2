<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\Payment;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BankReconciliationExportController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        $this->authorize('payments.reconcile');

        $exercise = Exercise::current();
        $filename = 'rapprochement-bancaire-'.($exercise?->fiscal_year ?? 'all').'-'.now()->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($exercise) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Référence', 'Ordonnancement', 'Bénéficiaire', 'Montant', 'Date paiement', 'Réf. banque', 'Statut', 'IBAN/Compte']);

            $query = Payment::query()
                ->with(['paymentOrder.liquidation.commitment.thirdParty', 'bankAccount'])
                ->orderBy('payment_date');

            if ($exercise) {
                $query->where('exercise_id', $exercise->id);
            }

            $query->chunk(200, function ($payments) use ($handle) {
                foreach ($payments as $payment) {
                    fputcsv($handle, [
                        $payment->reference,
                        $payment->paymentOrder?->reference,
                        $payment->paymentOrder?->liquidation?->commitment?->thirdParty?->legal_name,
                        $payment->amount,
                        $payment->payment_date?->format('Y-m-d'),
                        $payment->bank_reference,
                        $payment->status,
                        $payment->bankAccount?->iban_or_account,
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
