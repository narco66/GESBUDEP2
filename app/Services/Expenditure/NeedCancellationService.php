<?php

namespace App\Services\Expenditure;

use App\Models\Need;
use App\Models\NeedModification;
use App\Notifications\NeedDecisionNotification;
use App\Services\Workflow\WorkflowCoordinator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * ANNULATION maîtrisée d'une expression de besoins (Lot 7, §6.4). Avant validation, délègue à
 * NeedService::cancel (auto-annulation par le demandeur). Après validation, VÉRIFIE l'aval : un besoin
 * lié à une liquidation/ordonnancement/paiement ne peut pas être annulé directement (régularisation
 * requise) ; un engagement existant impose au préalable un dégagement/annulation d'engagement. L'impact
 * est figé et journalisé.
 */
class NeedCancellationService
{
    public function __construct(
        private readonly NeedService $needs,
        private readonly NeedImpactAnalysisService $impact,
        private readonly WorkflowCoordinator $workflow,
    ) {}

    /** Journalise une demande d'annulation (impact gelé). */
    public function requestCancellation(Need $need, string $userId, string $reason): NeedModification
    {
        return NeedModification::query()->create([
            'need_id' => $need->id,
            'type' => 'cancellation',
            'status' => 'requested',
            'reason' => trim($reason) ?: null,
            'impact' => $this->impact->analyze($need),
            'organization_unit_id' => $need->organization_unit_id,
            'requested_by' => $userId,
            'requested_at' => now(),
        ]);
    }

    public function cancel(Need $need, string $userId, string $reason): Need
    {
        // Avant validation : auto-annulation classique (demandeur).
        if (! $need->isImmutable()) {
            return $this->needs->cancel($need, $userId, $reason);
        }

        $impact = $this->impact->analyze($need);

        if ($impact['has_liquidation'] || $impact['has_ordonnancement'] || $impact['has_payment']) {
            throw ValidationException::withMessages(['status' => 'Besoin lié à une liquidation, un ordonnancement ou un paiement : traiter les impacts (régularisation) avant toute annulation.']);
        }
        if ($impact['committed'] > 0) {
            throw ValidationException::withMessages(['status' => 'Un engagement existe : procéder au dégagement ou à l\'annulation de l\'engagement avant d\'annuler le besoin.']);
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif d\'annulation est obligatoire.']);
        }

        $result = DB::transaction(function () use ($need, $userId, $reason, $impact) {
            $old = $need->status;
            $need->update(['status' => 'cancelled', 'current_step' => 'cancelled', 'updated_by' => $userId]);
            $this->workflow->transition($need, 'WF-NEED', $old, 'cancelled', 'cancel', null, 'needs.cancel', null, $reason);

            NeedModification::query()->create([
                'need_id' => $need->id,
                'type' => 'cancellation',
                'status' => 'applied',
                'reason' => $reason,
                'impact' => $impact,
                'amount_before' => (float) $need->estimated_amount,
                'organization_unit_id' => $need->organization_unit_id,
                'requested_by' => $userId,
                'requested_at' => now(),
                'decided_by' => $userId,
                'decided_at' => now(),
            ]);

            return $need->fresh();
        });

        $this->notify($need, 'cancelled', $reason);

        return $result;
    }

    private function notify(Need $need, string $decision, ?string $reason): void
    {
        $requester = $need->requester()->first();
        if ($requester) {
            Notification::send($requester, new NeedDecisionNotification($need->reference, $decision, $reason));
        }
    }
}
