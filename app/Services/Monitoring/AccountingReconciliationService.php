<?php

namespace App\Services\Monitoring;

use App\Enums\ReconciliationType;
use App\Models\BudgetLedgerEntry;
use App\Models\Exercise;
use App\Models\Payment;

/**
 * Module « Rapprochement comptable » — Lot 5 (§18). Rapproche les PAIEMENTS exécutés avec leurs
 * ÉCRITURES au grand livre budgétaire (`budget_ledger_entries` de type `payment`, source = Payment).
 * Détecte : paiement sans écriture, écriture d'un montant différent. Calcul depuis les sources ; seuls
 * les écarts sont persistés.
 */
class AccountingReconciliationService
{
    private const TOLERANCE = 0.01;

    private const EXECUTED = ['executed', 'accounted', 'in_reconciliation', 'reconciled', 'paid'];

    public function __construct(private readonly ReconciliationDifferenceRecorder $recorder) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function paymentAccounting(?Exercise $exercise = null, bool $persist = true): array
    {
        $exercise = $exercise ?? Exercise::current();
        $gaps = [];

        $payments = Payment::query()
            ->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))
            ->whereIn('status', self::EXECUTED)
            ->get();

        foreach ($payments as $payment) {
            $posted = (float) BudgetLedgerEntry::query()
                ->where('entry_type', 'payment')
                ->where('source_type', Payment::class)
                ->where('source_id', $payment->id)
                ->sum('debit');

            $amount = (float) $payment->amount;

            if ($posted <= self::TOLERANCE) {
                $gaps[] = $this->recorder->record(ReconciliationType::PaymentAccounting, 'missing_downstream', 'Payment', $payment->id, null, null, $amount, 0.0, 'high', 'Paiement exécuté sans écriture comptable.', null, $exercise, $persist);
            } elseif (abs($posted - $amount) > self::TOLERANCE) {
                $gaps[] = $this->recorder->record(ReconciliationType::PaymentAccounting, 'amount_gap', 'Payment', $payment->id, null, null, $amount, $posted, 'high', 'Écriture comptable d\'un montant différent du paiement.', null, $exercise, $persist);
            }
        }

        return array_filter($gaps);
    }
}
