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
 * RÉOUVERTURE EXCEPTIONNELLE d'une expression de besoins annulée/rejetée/clôturée (Lot 7, §6.5). Exige
 * une permission spécifique, un motif ET une référence d'autorisation formelle (journalisation
 * renforcée). Fige l'état avant réouverture (version immuable) puis ramène le besoin en brouillon
 * éditable. La version antérieure n'est jamais écrasée.
 */
class NeedReopeningService
{
    public function __construct(
        private readonly NeedVersioningService $versioning,
        private readonly WorkflowCoordinator $workflow,
    ) {}

    /**
     * @param  array<string, mixed>  $data  reason, authorization_reference
     */
    public function reopen(Need $need, string $userId, array $data): Need
    {
        if (! in_array($need->status, ['cancelled', 'closed', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un besoin annulé, rejeté ou clôturé peut être rouvert.']);
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de réouverture est obligatoire.']);
        }
        $authRef = trim((string) ($data['authorization_reference'] ?? ''));
        if ($authRef === '') {
            throw ValidationException::withMessages(['authorization_reference' => 'Une référence d\'autorisation formelle est obligatoire pour une réouverture.']);
        }

        $result = DB::transaction(function () use ($need, $userId, $reason, $authRef) {
            $this->versioning->snapshot($need, ['reason' => 'Avant réouverture.', 'user_id' => $userId]);

            $old = $need->status;
            $need->update([
                'status' => 'draft',
                'current_step' => 'draft',
                'revision_number' => (int) $need->revision_number + 1,
                'unlocked_fields' => null,
                'updated_by' => $userId,
            ]);
            $this->workflow->transition($need, 'WF-NEED', $old, 'draft', 'reopen', 'draft', 'needs.reopen', 'needs.update', $reason);

            NeedModification::query()->create([
                'need_id' => $need->id,
                'type' => 'reopening',
                'status' => 'applied',
                'reason' => $reason,
                'authorization_reference' => $authRef,
                'organization_unit_id' => $need->organization_unit_id,
                'requested_by' => $userId,
                'requested_at' => now(),
                'authorized_by' => $userId,
                'decided_by' => $userId,
                'decided_at' => now(),
            ]);

            return $need->fresh();
        });

        $this->notify($need, 'reopened', $reason);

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
