<?php

namespace App\Services\Monitoring;

use App\Enums\ReconciliationType;
use App\Models\BankStatement;
use App\Models\Exercise;
use App\Models\Payment;
use App\Services\Expenditure\PaymentService;
use Illuminate\Support\Facades\DB;

/**
 * Module « Rapprochement bancaire » — Lot 5 (§17). Importe des RELEVÉS bancaires persistés, RAPPROCHE
 * leurs mouvements aux paiements (par référence bancaire + montant), et enregistre les ÉCARTS
 * (paiement↔banque) : débit sans ordre, montant différent. Le rapprochement est ainsi auditable
 * (relevés stockés) au lieu d'opérer sur un tableau transitoire.
 */
class BankStatementReconciliationService
{
    private const TOLERANCE = 0.01;

    /** Paiements considérés comme exécutés et donc rapprochables. */
    private const PAYABLE = ['executed', 'accounted', 'in_reconciliation', 'reconciled', 'paid'];

    public function __construct(
        private readonly ReconciliationDifferenceRecorder $recorder,
        private readonly PaymentService $payments,
    ) {}

    /**
     * Importe un relevé et ses mouvements (persistés).
     *
     * @param  array<string, mixed>  $header
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function importStatement(array $header, array $lines, ?string $userId = null): BankStatement
    {
        $exercise = $header['exercise'] ?? Exercise::current();

        return DB::transaction(function () use ($header, $lines, $userId, $exercise) {
            $statement = BankStatement::query()->create([
                'reference' => $header['reference'] ?? $this->nextReference($exercise?->fiscal_year ?? (int) now()->format('Y')),
                'exercise_id' => $exercise?->id,
                'bank_name' => $header['bank_name'] ?? null,
                'account_number' => $header['account_number'] ?? null,
                'currency' => $header['currency'] ?? 'XAF',
                'period_start' => $header['period_start'] ?? null,
                'period_end' => $header['period_end'] ?? null,
                'opening_balance' => $header['opening_balance'] ?? 0,
                'closing_balance' => $header['closing_balance'] ?? 0,
                'source' => $header['source'] ?? 'import',
                'status' => 'imported',
                'imported_by' => $userId,
                'imported_at' => now(),
            ]);

            foreach ($lines as $line) {
                $amount = (float) ($line['amount'] ?? 0);
                $statement->movements()->create([
                    'value_date' => $line['value_date'] ?? null,
                    'operation_date' => $line['operation_date'] ?? null,
                    'label' => $line['label'] ?? null,
                    'bank_reference' => $line['bank_reference'] ?? null,
                    'amount' => abs($amount),
                    'direction' => $line['direction'] ?? ($amount < 0 ? 'debit' : 'credit'),
                    'currency' => $line['currency'] ?? ($header['currency'] ?? 'XAF'),
                    'match_status' => 'unmatched',
                ]);
            }

            return $statement;
        });
    }

    /**
     * Rapproche un relevé : associe chaque mouvement à un paiement et enregistre les écarts.
     *
     * @return array{matched: int, unmatched: int, discrepancy: int}
     */
    public function reconcile(BankStatement $statement, ?Exercise $exercise = null): array
    {
        $exercise = $exercise ?? $statement->exercise ?? Exercise::current();
        $matched = $unmatched = $discrepancy = 0;

        foreach ($statement->movements as $movement) {
            $payment = $movement->bank_reference
                ? Payment::query()->where('bank_reference', $movement->bank_reference)->whereIn('status', self::PAYABLE)->first()
                : null;

            if (! $payment) {
                $movement->update(['match_status' => 'unmatched', 'matched_payment_id' => null, 'matched_at' => null]);
                $unmatched++;
                if ($movement->direction === 'debit') {
                    $this->recorder->record(ReconciliationType::PaymentBank, 'orphan', 'BankMovement', $movement->id, null, null, 0.0, (float) $movement->amount, 'high', 'Débit bancaire sans ordre de paiement rattaché.', null, $exercise);
                }

                continue;
            }

            if (abs((float) $payment->amount - (float) $movement->amount) <= self::TOLERANCE) {
                $movement->update(['match_status' => 'matched', 'matched_payment_id' => $payment->id, 'matched_at' => now()]);
                $matched++;
                $this->tryReconcile($payment);
            } else {
                $movement->update(['match_status' => 'discrepancy', 'matched_payment_id' => $payment->id, 'matched_at' => now()]);
                $discrepancy++;
                $this->recorder->record(ReconciliationType::PaymentBank, 'amount_gap', 'Payment', $payment->id, 'BankMovement', $movement->id, (float) $payment->amount, (float) $movement->amount, 'high', 'Montant du débit bancaire différent du paiement.', null, $exercise);
            }
        }

        $statement->update(['status' => 'reconciled', 'reconciled_at' => now()]);

        return ['matched' => $matched, 'unmatched' => $unmatched, 'discrepancy' => $discrepancy];
    }

    /**
     * Rapproche tous les relevés non encore rapprochés d'un exercice.
     *
     * @return array{matched: int, unmatched: int, discrepancy: int, statements: int}
     */
    public function reconcileAll(?Exercise $exercise = null): array
    {
        $exercise = $exercise ?? Exercise::current();
        $totals = ['matched' => 0, 'unmatched' => 0, 'discrepancy' => 0, 'statements' => 0];

        $statements = BankStatement::query()
            ->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))
            ->where('status', 'imported')
            ->with('movements')
            ->get();

        foreach ($statements as $statement) {
            $result = $this->reconcile($statement, $exercise);
            $totals['matched'] += $result['matched'];
            $totals['unmatched'] += $result['unmatched'];
            $totals['discrepancy'] += $result['discrepancy'];
            $totals['statements']++;
        }

        return $totals;
    }

    private function tryReconcile(Payment $payment): void
    {
        if (in_array($payment->status, ['executed', 'accounted', 'in_reconciliation'], true)) {
            try {
                $this->payments->reconcile($payment);
            } catch (\Throwable) {
                // Rapprochement métier indisponible dans ce contexte : le mouvement reste marqué rapproché.
            }
        }
    }

    private function nextReference(int $year): string
    {
        $last = BankStatement::query()->where('reference', 'like', "REL-{$year}-%")->orderByDesc('reference')->value('reference');
        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        return sprintf('REL-%d-%04d', $year, $next);
    }
}
