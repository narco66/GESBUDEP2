<?php

namespace App\Services\Integration;

use App\Models\Exercise;
use App\Models\Payment;
use App\Services\Expenditure\PaymentService;
use Illuminate\Support\Facades\DB;

class BankReconciliationService
{
    public function __construct(private readonly PaymentService $paymentService) {}

    /**
     * @param  array<int, array{bank_reference: string, amount: float}>  $transactions
     * @return array{matched: int, unmatched: int, errors: array<int, string>}
     */
    public function reconcileTransactions(array $transactions, ?Exercise $exercise = null): array
    {
        $matched = 0;
        $unmatched = 0;
        $errors = [];

        DB::transaction(function () use ($transactions, $exercise, &$matched, &$unmatched, &$errors) {
            foreach ($transactions as $index => $tx) {
                $bankRef = trim($tx['bank_reference'] ?? '');
                $amount = (float) ($tx['amount'] ?? 0);

                if ($bankRef === '') {
                    continue;
                }

                $query = Payment::query()
                    ->where('bank_reference', $bankRef)
                    ->where('status', 'executed');

                if ($exercise) {
                    $query->where('exercise_id', $exercise->id);
                }

                $payment = $query->first();

                if (! $payment) {
                    $unmatched++;

                    continue;
                }

                if ($amount > 0 && abs((float) $payment->amount - $amount) > 0.01) {
                    $errors[] = 'Transaction '.($index + 1)." : montant incohérent pour {$bankRef}.";
                    $unmatched++;

                    continue;
                }

                $this->paymentService->reconcile($payment);
                $matched++;
            }
        });

        return compact('matched', 'unmatched', 'errors');
    }
}
