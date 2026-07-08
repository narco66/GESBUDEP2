<?php

namespace App\Services\Expenditure;

use App\Models\CommitmentLine;
use App\Models\CreditReservation;
use App\Services\Budget\BudgetLedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreditReservationService
{
    public function __construct(private readonly BudgetLedgerService $ledger) {}

    public function reserve(CommitmentLine $line, string $userId): CreditReservation
    {
        return DB::transaction(function () use ($line, $userId) {
            $line->loadMissing(['budgetLine.allocation', 'creditReservation']);

            if ($line->creditReservation?->status === 'active') {
                throw ValidationException::withMessages(['reservation' => 'Crédit déjà réservé pour cette ligne.']);
            }

            $budgetLine = $line->budgetLine;
            $budgetLine->allocation()->lockForUpdate()->first();

            $balances = $this->ledger->lineBalances($budgetLine);
            $amount = (float) $line->amount;

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Montant invalide.']);
            }

            if ($amount > $balances['available']) {
                throw ValidationException::withMessages([
                    'amount' => 'Crédit insuffisant. Disponible : '.number_format($balances['available'], 0, ',', ' ').' FCFA',
                ]);
            }

            // Durée de validité par défaut : la réservation expire si elle n'est pas consommée
            // dans le délai (règle métier — une réservation expirée ne peut pas être visée).
            $validityDays = 90;

            return CreditReservation::query()->create([
                'commitment_line_id' => $line->id,
                'budget_line_id' => $budgetLine->id,
                'reservation_date' => now()->toDateString(),
                'amount' => $amount,
                'released_amount' => 0,
                'status' => 'active',
                'validity_days' => $validityDays,
                'expires_at' => now()->addDays($validityDays)->toDateString(),
                'created_by' => $userId,
            ]);
        });
    }

    public function release(CreditReservation $reservation): CreditReservation
    {
        $reservation->update([
            'released_amount' => $reservation->amount,
            'status' => 'closed',
            'closed_at' => now(),
        ]);

        return $reservation->fresh();
    }
}
