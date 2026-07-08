<?php

namespace App\Services\Expenditure;

use App\Models\Need;
use App\Models\NeedModification;
use App\Models\NeedVersion;
use App\Notifications\NeedDecisionNotification;
use App\Services\Workflow\SodService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * RÉVISION d'une expression de besoins validée (Lot 4, §6.1). Circuit : demande → autorisation (SoD) →
 * application. La demande FIGE la version validée (snapshot immuable) et enregistre l'analyse d'impact ;
 * l'autorisation bascule le besoin en révision (déverrouillage) ; l'application crée une NOUVELLE version
 * et resoumet le besoin au circuit de validation. La version validée n'est jamais écrasée.
 */
class NeedRevisionService
{
    public function __construct(
        private readonly NeedVersioningService $versioning,
        private readonly NeedImpactAnalysisService $impact,
        private readonly NeedService $needs,
        private readonly SodService $sod,
        private readonly NeedVersionComparisonService $comparison,
        private readonly NeedValidationResetService $validationReset,
    ) {}

    /**
     * Demande de révision d'un besoin validé : fige la version validée + journalise (impact gelé).
     *
     * @param  array<string, mixed>  $data  reason, fields[]
     */
    public function requestRevision(Need $need, string $userId, array $data): NeedModification
    {
        if (! $need->isImmutable()) {
            throw ValidationException::withMessages(['status' => 'Seule une expression validée peut faire l\'objet d\'une révision.']);
        }

        return DB::transaction(function () use ($need, $userId, $data) {
            $impact = $this->impact->analyze($need);
            $version = $this->versioning->snapshot($need, ['reason' => 'Version validée (avant révision).', 'user_id' => $userId]);

            $fields = array_values(array_intersect($data['fields'] ?? [], array_keys(NeedCorrectionService::CORRECTABLE_FIELDS)));
            $changeTypes = $this->impact->classifyChange($fields);

            return NeedModification::query()->create([
                'need_id' => $need->id,
                'need_version_id' => $version->id,
                'type' => 'revision',
                'status' => 'requested',
                'reason' => trim((string) ($data['reason'] ?? '')) ?: null,
                'unlocked_fields' => $fields ?: null,
                'impact' => $impact,
                'validations_to_reset' => $this->impact->validationsToReset($fields),
                'change_type' => $changeTypes ? implode(',', $changeTypes) : null,
                'organization_unit_id' => $need->organization_unit_id,
                'requested_by' => $userId,
                'requested_at' => now(),
            ]);
        });
    }

    /** Autorisation de révision (SoD : autorisateur ≠ demandeur) → bascule le besoin en révision. */
    public function authorizeRevision(NeedModification $modification, string $userId, array $data = []): NeedModification
    {
        $this->assertPendingRevision($modification);
        $this->sod->assertDistinctActor($modification->requested_by, $userId, 'l\'autorisation de révision');

        $need = $modification->need;

        DB::transaction(function () use ($modification, $need, $userId, $data) {
            $modification->update([
                'status' => 'authorized',
                'authorized_by' => $userId,
                'authorization_reference' => $data['authorization_reference'] ?? null,
                'decided_by' => $userId,
                'decided_at' => now(),
            ]);
            $need->update([
                'status' => 'under_revision',
                'current_step' => 'under_revision',
                'unlocked_fields' => $modification->unlocked_fields,
                'original_amount' => $need->original_amount ?? $need->estimated_amount,
                'updated_by' => $userId,
            ]);
        });

        $this->notify($need, 'revision', $modification->reason);

        return $modification->fresh();
    }

    public function refuseRevision(NeedModification $modification, string $userId, string $reason): NeedModification
    {
        $this->assertPendingRevision($modification);
        $this->sod->assertDistinctActor($modification->requested_by, $userId, 'le refus de révision');

        $modification->update([
            'status' => 'refused',
            'reason' => $modification->reason.' — Refus : '.$reason,
            'decided_by' => $userId,
            'decided_at' => now(),
        ]);

        return $modification->fresh();
    }

    /**
     * Applique la révision : modifie les champs déverrouillés, crée une NOUVELLE version et resoumet le
     * besoin au circuit de validation. La version validée précédente reste immuable.
     *
     * @param  array<string, mixed>  $changes
     */
    public function applyRevision(Need $need, string $userId, array $changes): NeedVersion
    {
        if ($need->status !== 'under_revision') {
            throw ValidationException::withMessages(['status' => 'Ce besoin n\'est pas en cours de révision.']);
        }

        $modification = NeedModification::query()
            ->where('need_id', $need->id)->where('type', 'revision')->where('status', 'authorized')
            ->latest('created_at')->first();

        $unlocked = (array) ($need->unlocked_fields ?? []);
        $unlocked = $unlocked !== [] ? $unlocked : array_keys(NeedCorrectionService::CORRECTABLE_FIELDS);

        // Version de référence (validée figée à la demande) pour le calcul du diff / reprise validations.
        $baseline = $need->versions()->first();

        $version = DB::transaction(function () use ($need, $userId, $changes, $unlocked, $modification, $baseline) {
            $header = [];
            foreach (['subject', 'justification', 'beneficiary', 'desired_date', 'observations', 'budget_line_id'] as $field) {
                if (in_array($field, $unlocked, true) && array_key_exists($field, $changes)) {
                    $header[$field] = $changes[$field] !== '' ? $changes[$field] : null;
                }
            }
            if ($header !== []) {
                $need->update(array_merge($header, ['updated_by' => $userId]));
            }
            if (in_array('lines', $unlocked, true) && isset($changes['lines'])) {
                $this->needs->syncLines($need, $changes['lines']);
            } elseif (array_key_exists('budget_line_id', $header)) {
                $need->update($this->needs->classifyPap($need->fresh('lines')));
            }

            // REPRISE CIBLÉE : selon les champs réellement modifiés, re-validation totale ou automatique.
            $changedFields = $baseline ? $this->comparison->changedFieldsFromNeed($baseline, $need->fresh('lines')) : [];
            $reset = $this->validationReset->determine($changedFields);

            $need->update([
                'revision_number' => (int) $need->revision_number + 1,
                'unlocked_fields' => null,
                'status' => $reset['target_status'],
                'current_step' => $reset['target_status'],
                'submitted_at' => $reset['requires_revalidation'] ? now() : $need->submitted_at,
                'updated_by' => $userId,
            ]);

            $version = $this->versioning->snapshot($need->fresh('lines'), [
                'reason' => $modification?->reason,
                'change_type' => $reset['change_types'] ? implode(',', $reset['change_types']) : null,
                'user_id' => $userId,
            ]);

            $modification?->update([
                'status' => 'applied',
                'need_version_id' => $version->id,
                'change_type' => $reset['change_types'] ? implode(',', $reset['change_types']) : null,
                'validations_to_reset' => $reset['validations_to_reset'],
                'metadata' => ['changed_fields' => $changedFields, 'requires_revalidation' => $reset['requires_revalidation']],
            ]);

            return $version;
        });

        return $version;
    }

    private function assertPendingRevision(NeedModification $modification): void
    {
        if ($modification->type !== 'revision' || $modification->status !== 'requested') {
            throw ValidationException::withMessages(['status' => 'Aucune demande de révision en attente.']);
        }
    }

    private function notify(Need $need, string $decision, ?string $reason): void
    {
        $requester = $need->requester()->first();
        if ($requester) {
            Notification::send($requester, new NeedDecisionNotification($need->reference, $decision, $reason));
        }
    }
}
