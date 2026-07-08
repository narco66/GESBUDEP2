<?php

namespace App\Services\Expenditure;

use App\Models\Need;
use App\Models\NeedModification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * EXPRESSION COMPLÉMENTAIRE (Lot 6, §6.2). Lorsqu'un besoin validé doit être augmenté, on ne modifie
 * JAMAIS rétroactivement la version validée : on crée une NOUVELLE expression de besoins liée à
 * l'initiale (`parent_need_id`), avec ses propres lignes et son propre circuit de validation. Le total
 * théorique (initial + complément) est journalisé sur le besoin initial.
 */
class NeedSupplementService
{
    public function __construct(private readonly NeedService $needs) {}

    /**
     * Crée une expression complémentaire liée au besoin initial (brouillon, à soumettre ensuite).
     *
     * @param  array<string, mixed>  $data  reason, lines[], budget_line_id?
     */
    public function createSupplement(Need $original, string $userId, array $data): Need
    {
        if (! $original->isImmutable()) {
            throw ValidationException::withMessages(['status' => 'Une expression complémentaire ne se crée qu\'à partir d\'un besoin validé.']);
        }

        $lines = $data['lines'] ?? [];
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Ajoutez au moins une ligne au complément.']);
        }

        return DB::transaction(function () use ($original, $userId, $data, $lines) {
            $supplement = $this->needs->create([
                'exercise_id' => $original->exercise_id,
                'reference' => $this->needs->generateReference($original->exercise?->fiscal_year ?? (int) now()->format('Y')),
                'organization_unit_id' => $original->organization_unit_id,
                'budget_line_id' => $data['budget_line_id'] ?? $original->budget_line_id,
                'currency_id' => $original->currency_id,
                'need_type' => $original->need_type,
                'priority' => $original->priority,
                'subject' => 'Complément — '.$original->subject,
                'justification' => trim((string) ($data['reason'] ?? '')) ?: 'Besoin complémentaire.',
                'parent_need_id' => $original->id,
                'lines' => $lines,
            ], $userId);

            $newTotal = (float) $original->estimated_amount + (float) $supplement->estimated_amount;

            NeedModification::query()->create([
                'need_id' => $original->id,
                'type' => 'supplement',
                'status' => 'applied',
                'reason' => trim((string) ($data['reason'] ?? '')) ?: null,
                'amount_before' => (float) $original->estimated_amount,
                'amount_after' => $newTotal,
                'organization_unit_id' => $original->organization_unit_id,
                'requested_by' => $userId,
                'requested_at' => now(),
                'metadata' => ['supplement_need_id' => $supplement->id, 'supplement_reference' => $supplement->reference],
            ]);

            return $supplement;
        });
    }
}
