<?php

namespace App\Services\Expenditure;

use App\Models\Commitment;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Services\Expenditure\Concerns\GeneratesDocumentReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Réception quantitative & qualitative des livraisons d'un engagement, et procès-verbal associé
 * (provisoire / définitif / avec réserves / rejet). Contrôles serveur : quantités reçues ≤
 * commandées, acceptées ≤ reçues ; une réception rejetée bloque la liquidation (voir
 * LiquidationService::createFromCommitment).
 */
class ReceptionService
{
    use GeneratesDocumentReference;

    public function generateReference(int $fiscalYear): string
    {
        return $this->nextReference(GoodsReceipt::class, 'REC', $fiscalYear);
    }

    /**
     * Enregistre une réception (statut « brouillon ») avec ses lignes rapprochées des lignes
     * d'engagement. Le PV est prononcé ensuite via decide().
     *
     * @param  array<int, array{commitment_line_id?: ?string, description?: ?string, ordered_qty?: float|int, received_qty?: float|int, accepted_qty?: float|int, unit_price?: float|int}>  $lines
     */
    public function create(Commitment $commitment, array $data, array $lines, string $userId): GoodsReceipt
    {
        $commitment->loadMissing('exercise');

        return DB::transaction(function () use ($commitment, $data, $lines, $userId) {
            $receipt = GoodsReceipt::query()->create([
                'exercise_id' => $commitment->exercise_id,
                'commitment_id' => $commitment->id,
                'liquidation_id' => $data['liquidation_id'] ?? null,
                'reference' => $data['reference'] ?? $this->generateReference($commitment->exercise->fiscal_year),
                'reception_type' => $data['reception_type'] ?? 'provisional',
                'reception_date' => $data['reception_date'] ?? now()->toDateString(),
                'location' => $data['location'] ?? null,
                'commission_members' => $data['commission_members'] ?? null,
                'observations' => $data['observations'] ?? null,
                'status' => 'draft',
                'pv_status' => 'draft',
                'created_by' => $userId,
            ]);

            $anyRejected = false;
            $anyAccepted = false;
            foreach ($lines as $line) {
                $ordered = max(0, (float) ($line['ordered_qty'] ?? 0));
                $received = max(0, (float) ($line['received_qty'] ?? 0));
                $accepted = max(0, (float) ($line['accepted_qty'] ?? $received));

                // Contrôles quantitatifs : on ne peut ni recevoir plus que commandé, ni accepter
                // plus que reçu (les quantités acceptées se distinguent des quantités livrées).
                if ($ordered > 0 && $received > $ordered + 0.0001) {
                    throw ValidationException::withMessages(['received_qty' => 'La quantité reçue dépasse la quantité commandée.']);
                }
                if ($accepted > $received + 0.0001) {
                    throw ValidationException::withMessages(['accepted_qty' => 'La quantité acceptée dépasse la quantité reçue.']);
                }
                $rejected = round($received - $accepted, 4);
                $anyRejected = $anyRejected || $rejected > 0.0001;
                $anyAccepted = $anyAccepted || $accepted > 0.0001;

                GoodsReceiptLine::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'commitment_line_id' => $line['commitment_line_id'] ?? null,
                    'description' => $line['description'] ?? null,
                    'ordered_qty' => $ordered,
                    'received_qty' => $received,
                    'accepted_qty' => $accepted,
                    'rejected_qty' => $rejected,
                    'unit_price' => max(0, (float) ($line['unit_price'] ?? 0)),
                    'conformity' => $rejected > 0.0001 ? 'partial' : 'total',
                ]);
            }

            $receipt->update([
                'conformity' => match (true) {
                    ! $anyAccepted => 'non_conforme',
                    $anyRejected => 'partial',
                    default => 'total',
                },
            ]);

            return $receipt->fresh(['lines']);
        });
    }

    /**
     * Prononce le procès-verbal de réception : provisoire, définitif, avec réserves ou de rejet.
     * Une réception « avec réserves » consigne les réserves ; un « rejet » bloquera la liquidation.
     */
    public function decide(GoodsReceipt $receipt, string $decision, string $userId, ?string $reserves = null): GoodsReceipt
    {
        if (! in_array($decision, ['provisional', 'final', 'reserves', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => 'Décision de réception invalide.']);
        }
        if ($decision === 'reserves' && trim((string) $reserves) === '') {
            throw ValidationException::withMessages(['reserves' => 'Les réserves doivent être précisées.']);
        }

        return DB::transaction(function () use ($receipt, $decision, $userId, $reserves) {
            $receipt->update([
                'pv_status' => $decision,
                'has_reserves' => $decision === 'reserves',
                'reserves' => $decision === 'reserves' ? trim((string) $reserves) : $receipt->reserves,
                'conformity' => match ($decision) {
                    'rejected' => 'non_conforme',
                    'reserves' => 'reserves',
                    default => $receipt->conformity,
                },
                'status' => $decision === 'rejected' ? 'rejected' : 'received',
                'decided_by' => $userId,
                'decided_at' => now(),
            ]);

            return $receipt->fresh(['lines']);
        });
    }
}
