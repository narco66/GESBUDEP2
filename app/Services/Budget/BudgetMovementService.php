<?php

namespace App\Services\Budget;

use App\Models\BudgetMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BudgetMovementService
{
    public function __construct(private readonly BudgetLedgerService $ledger) {}

    public function approveTransfer(array $data, string $userId): BudgetMovement
    {
        return DB::transaction(function () use ($data, $userId) {
            $source = \App\Models\BudgetLine::query()->with(['allocation', 'version.budget'])->findOrFail($data['source_line_id']);
            $target = \App\Models\BudgetLine::query()->with('allocation')->findOrFail($data['target_line_id']);

            $amount = (float) $data['amount'];
            $balances = $this->ledger->lineBalances($source);

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Le montant doit être positif.']);
            }

            if ($amount > $balances['available']) {
                throw ValidationException::withMessages([
                    'amount' => 'Crédit insuffisant. Disponible : '.number_format($balances['available'], 0, ',', ' ').' FCFA',
                ]);
            }

            $reference = $data['reference'] ?? 'MOV-'.now()->format('YmdHis');

            $movement = BudgetMovement::query()->create([
                'exercise_id' => $source->version->budget->exercise_id,
                'movement_type' => $data['movement_type'],
                'reference' => $reference,
                'source_line_id' => $source->id,
                'target_line_id' => $target->id,
                'amount' => $amount,
                'effective_date' => $data['effective_date'] ?? now()->toDateString(),
                'status' => 'approved',
                'reason' => $data['reason'] ?? null,
                'approved_by' => $userId,
            ]);

            $this->ledger->postMovementEntries($source, $target, $amount, $reference, $movement->id);

            return $movement;
        });
    }
}
