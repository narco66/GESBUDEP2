<?php

namespace App\Services\Expenditure;

use App\Models\Need;
use App\Models\NeedModification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RÉDUCTION du montant validé d'un besoin (Lot 6, §6.3), bornée au montant NON ENGAGÉ :
 *   montant réductible = montant validé − montant déjà engagé.
 * La réduction ne peut jamais descendre sous le cumul déjà engagé. Elle fige la version avant/après
 * (snapshots immuables) et journalise l'opération. Le montant validé de référence (`original_amount`)
 * est conservé.
 */
class NeedReductionService
{
    public function __construct(
        private readonly CommitmentService $commitments,
        private readonly NeedVersioningService $versioning,
    ) {}

    public function reduce(Need $need, string $userId, float $newAmount, string $reason): Need
    {
        if (! $need->isImmutable()) {
            throw ValidationException::withMessages(['status' => 'Seul un besoin validé peut être réduit.']);
        }

        $current = (float) $need->estimated_amount;
        $committed = $this->commitments->committedAmount($need);

        if ($newAmount >= $current) {
            throw ValidationException::withMessages(['amount' => 'Le nouveau montant doit être inférieur au montant validé.']);
        }
        if ($newAmount < $committed) {
            throw ValidationException::withMessages(['amount' => 'La réduction ne peut pas descendre sous le montant déjà engagé ('.number_format($committed, 0, ',', ' ').').']);
        }

        return DB::transaction(function () use ($need, $userId, $newAmount, $reason, $current) {
            // Fige la version avant réduction.
            $this->versioning->snapshot($need, ['reason' => 'Avant réduction.', 'user_id' => $userId]);

            Need::allowingModification(function () use ($need, $newAmount, $current, $userId) {
                $need->update([
                    'original_amount' => $need->original_amount ?? $current,
                    'estimated_amount' => $newAmount,
                    'revision_number' => (int) $need->revision_number + 1,
                    'updated_by' => $userId,
                ]);
            });

            NeedModification::query()->create([
                'need_id' => $need->id,
                'type' => 'reduction',
                'status' => 'applied',
                'change_type' => 'financial',
                'reason' => trim($reason) ?: null,
                'amount_before' => $current,
                'amount_after' => $newAmount,
                'organization_unit_id' => $need->organization_unit_id,
                'requested_by' => $userId,
                'requested_at' => now(),
            ]);

            // Fige la version réduite.
            $this->versioning->snapshot($need->fresh('lines'), ['reason' => 'Réduction : '.$reason, 'change_type' => 'financial', 'user_id' => $userId]);

            return $need->fresh();
        });
    }
}
