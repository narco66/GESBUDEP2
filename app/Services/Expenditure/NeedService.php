<?php

namespace App\Services\Expenditure;

use App\Enums\PapAlignment;
use App\Models\BudgetLine;
use App\Models\Need;
use App\Models\NeedLine;
use App\Models\NeedValidationLog;
use App\Models\StatusHistory;
use App\Models\User;
use App\Notifications\NeedDecisionNotification;
use App\Services\Expenditure\Concerns\GeneratesDocumentReference;
use App\Services\Workflow\SodService;
use App\Services\Workflow\WorkflowCoordinator;
use App\Services\Workflow\WorkflowService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie de l'expression de besoin (workflow multi-niveaux — Lot 2).
 *
 * États : draft → submitted → in_review → approved, avec boucle de retour (returned → submitted),
 * rejet (rejected) et annulation par le demandeur (cancelled). La transition submitted → approved
 * reste possible en un temps (validation simple) ; la revue N1 (in_review) est l'étage intermédiaire
 * du circuit à deux niveaux.
 *
 * Séparation des fonctions : le demandeur ne peut ni réviser, ni valider, ni retourner, ni rejeter
 * son propre besoin ; et le valideur final ne peut pas être le réviseur de niveau 1.
 */
class NeedService
{
    use GeneratesDocumentReference;

    public function __construct(
        private readonly WorkflowCoordinator $workflow,
        private readonly SodService $sod,
        private readonly NeedValidationResolverService $validationResolver,
        private readonly WorkflowService $workflowService,
        private readonly CommitmentService $commitmentService,
    ) {}

    public function generateReference(int $fiscalYear): string
    {
        return $this->nextReference(Need::class, 'EB', $fiscalYear);
    }

    public function create(array $data, string $userId): Need
    {
        return DB::transaction(function () use ($data, $userId) {
            $lines = $this->normalizeLines($data['lines'] ?? []);
            unset($data['lines']);

            $need = Need::query()->create(array_merge($data, [
                'estimated_amount' => $this->linesTotal($lines),
                'status' => 'draft',
                'current_step' => 'draft',
                'requester_id' => $userId,
                'created_by' => $userId,
            ]));

            foreach ($lines as $line) {
                NeedLine::query()->create(array_merge($line, ['need_id' => $need->id]));
            }

            $need->update($this->classifyPap($need->fresh('lines')));

            $this->workflow->transition($need, 'WF-NEED', null, 'draft', 'created', 'draft');

            return $need->fresh('lines');
        });
    }

    /**
     * Rattachement PAP DÉRIVÉ des imputations (Lot 4). Chaque ligne est imputée sur sa propre
     * ligne budgétaire, à défaut sur celle d'en-tête ; une ligne budgétaire porte (PAP) ou non
     * (hors-PAP) un pap_item_id. Le besoin est « aligned » (100 % PAP), « off_pap » (100 % hors-PAP)
     * ou « mixed ». Quand toutes les imputations PAP visent la MÊME activité, pap_item_id d'en-tête
     * est renseigné (permet l'affichage du cadre RBM) ; sinon null.
     *
     * @return array{pap_status: string, pap_item_id: ?string}
     */
    public function classifyPap(Need $need): array
    {
        $need->loadMissing('lines');

        $budgetIds = $need->lines
            ->map(fn (NeedLine $l) => $l->budget_line_id ?? $need->budget_line_id)
            ->filter()
            ->unique();

        if ($budgetIds->isEmpty() && $need->budget_line_id) {
            $budgetIds = collect([$need->budget_line_id]);
        }

        $papByLine = BudgetLine::query()->whereIn('id', $budgetIds)->pluck('pap_item_id', 'id');
        $total = $papByLine->count();
        $papItemIds = $papByLine->filter();
        $papCount = $papItemIds->count();

        if ($total === 0 || $papCount === 0) {
            return ['pap_status' => PapAlignment::OffPap->value, 'pap_item_id' => null];
        }

        if ($papCount < $total) {
            return ['pap_status' => PapAlignment::Mixed->value, 'pap_item_id' => null];
        }

        $distinct = $papItemIds->unique();

        return [
            'pap_status' => PapAlignment::Aligned->value,
            'pap_item_id' => $distinct->count() === 1 ? $distinct->first() : null,
        ];
    }

    /**
     * Normalise et RECALCULE les lignes côté serveur (Lot 3 — calculs) :
     * le montant estimé de chaque ligne est (quantité × prix unitaire) arrondi à 4 décimales,
     * jamais la valeur transmise par le client. Seuls les champs autorisés sont conservés.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    public function normalizeLines(array $lines): array
    {
        return collect($lines)->map(function (array $l) {
            $qty = (float) ($l['quantity'] ?? 0);
            $unit = (float) ($l['unit_price'] ?? 0);

            return [
                'item_type' => $l['item_type'] ?? 'goods',
                'unit_of_measure' => $l['unit_of_measure'] ?? null,
                'description' => $l['description'] ?? '',
                'quantity' => $qty,
                'unit_price' => $unit,
                'estimated_amount' => round($qty * $unit, 4),
                'budget_line_id' => $l['budget_line_id'] ?? null,
                'requested_date' => $l['requested_date'] ?? null,
                'specifications' => $l['specifications'] ?? null,
            ];
        })->all();
    }

    /** Total du besoin = Σ des montants estimés des lignes recalculées. */
    public function linesTotal(array $lines): float
    {
        return round(collect($lines)->sum(fn ($l) => (float) ($l['estimated_amount'] ?? 0)), 4);
    }

    /**
     * Remplace les lignes d'un besoin (brouillon/retourné) et resynchronise le total d'en-tête.
     * Les anciennes lignes sont supprimées logiquement (historique conservé — Lot 1).
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function syncLines(Need $need, array $lines): Need
    {
        $normalized = $this->normalizeLines($lines);

        return DB::transaction(function () use ($need, $normalized) {
            $need->lines()->delete();
            foreach ($normalized as $line) {
                $need->lines()->create($line);
            }
            $need->update(array_merge(
                ['estimated_amount' => $this->linesTotal($normalized)],
                $this->classifyPap($need->fresh('lines')),
            ));

            return $need->fresh('lines');
        });
    }

    /** Suppression explicite d'un brouillon (soft delete + audit). */
    public function deleteDraft(Need $need, string $userId): void
    {
        if ($need->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Seuls les brouillons peuvent être supprimés.']);
        }

        DB::transaction(function () use ($need, $userId) {
            $need->lines()->delete();
            $need->update(['updated_by' => $userId]);
            $need->delete();
        });
    }

    /** Soumission par le demandeur : draft|returned|awaiting_completion → submitted. */
    public function submit(Need $need): Need
    {
        if (! in_array($need->status, ['draft', 'returned', 'awaiting_completion'], true)) {
            throw ValidationException::withMessages(['status' => 'Seuls les brouillons, besoins retournés ou en attente de complément peuvent être soumis.']);
        }

        if ($need->lines()->count() === 0) {
            throw ValidationException::withMessages(['lines' => 'Ajoutez au moins une ligne de besoin.']);
        }

        return DB::transaction(function () use ($need) {
            $old = $need->status;
            $need->update([
                'status' => 'submitted',
                'submitted_at' => $need->submitted_at ?? now(),
                'current_step' => 'submitted',
            ]);
            $this->workflow->transition($need, 'WF-NEED', $old, 'submitted', 'submit', 'submit', 'needs.update', null);

            $fresh = $this->validationResolver->assignValidators($need->fresh());
            $this->notifyLevelValidators($fresh, 'n1', 'Revue N1 requise');

            return $fresh;
        });
    }

    /** Revue de niveau 1 (prise en charge) : submitted → in_review. Réviseur ≠ demandeur. */
    public function review(Need $need, string $userId, ?string $comment = null): Need
    {
        if ($need->status !== 'submitted') {
            throw ValidationException::withMessages(['status' => 'Seul un besoin soumis peut être pris en revue.']);
        }

        $user = User::query()->findOrFail($userId);
        $candidate = $this->validationResolver->assertCanPerformN1($need, $user);

        return DB::transaction(function () use ($need, $userId, $comment, $user, $candidate) {
            $need->update([
                'status' => 'in_review',
                'current_step' => 'in_review',
                'updated_by' => $userId,
            ]);
            $this->workflow->transition($need, 'WF-NEED', 'submitted', 'in_review', 'review', 'review', 'needs.validate', null, $comment);
            $this->validationResolver->logValidation($need, $user, 'n1', 'review', $candidate, $comment, request()->ip());

            $fresh = $need->fresh();
            $this->notifyLevelValidators($fresh, 'n2', 'Validation N2 requise');

            return $fresh;
        });
    }

    /**
     * Validation finale N2 : depuis in_review (après N1) ou submitted (validation N2 directe).
     * Clôture le circuit, transforme automatiquement le besoin en engagement à traiter.
     */
    public function approve(Need $need, string $userId): Need
    {
        if (! in_array($need->status, ['submitted', 'in_review'], true)) {
            throw ValidationException::withMessages(['status' => 'Le besoin doit être soumis pour validation finale.']);
        }

        $user = User::query()->findOrFail($userId);
        $candidate = $this->validationResolver->assertCanPerformN2($need, $user);
        $directN2 = $need->status === 'submitted';

        if ($need->status === 'in_review') {
            $this->sod->assertDistinctActor($this->reviewerId($need), $userId, 'la validation finale (déjà réviseur de niveau 1)');
        }

        $result = DB::transaction(function () use ($need, $userId, $user, $candidate, $directN2) {
            $old = $need->status;

            if ($directN2) {
                $this->validationResolver->logSystemEvent(
                    $need,
                    $user,
                    'n1',
                    'skipped_implicit',
                    'Validation N1 implicitement couverte par la validation N2 directe.',
                    null,
                    request()->ip(),
                );
            }

            $need->update([
                'status' => 'approved',
                'approved_at' => now(),
                'validated_by' => $userId,
                'current_step' => 'approved',
                'updated_by' => $userId,
            ]);
            $this->workflow->transition($need, 'WF-NEED', $old, 'approved', 'approve', 'approve', 'needs.validate');

            $decision = $directN2 ? 'approve_direct' : 'approve';
            $this->validationResolver->logValidation(
                $need,
                $user,
                'n2',
                $decision,
                $candidate,
                $directN2 ? 'Validation N2 directe — circuit N1 contourné.' : null,
                request()->ip(),
            );

            $commitment = $this->commitmentService->spawnFromApprovedNeed($need->fresh(), $userId);

            $this->validationResolver->logSystemEvent(
                $need,
                $user,
                'n2',
                'transformed_to_commitment',
                "Engagement {$commitment->reference} créé — statut « à traiter ».",
                $commitment->id,
                request()->ip(),
            );

            return $need->fresh(['commitments']);
        });

        $this->notifyRequester($need, 'approved');

        return $result;
    }

    /** Retour pour correction : submitted|in_review → returned (motif obligatoire). Acteur ≠ demandeur. */
    public function returnForCorrection(Need $need, string $userId, string $reason): Need
    {
        if (! in_array($need->status, ['submitted', 'in_review'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un besoin soumis ou en revue peut être retourné.']);
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de retour est obligatoire.']);
        }

        $user = User::query()->findOrFail($userId);
        $this->assertCanActOnCurrentLevel($need, $user);
        $level = $need->status === 'submitted' ? 'n1' : 'n2';

        $result = DB::transaction(function () use ($need, $userId, $reason, $user, $level) {
            $old = $need->status;
            $need->update([
                'status' => 'returned',
                'current_step' => 'returned',
                'updated_by' => $userId,
            ]);
            // stepCode null : « return » n'est pas une étape d'avancement ; on notifie le demandeur.
            $this->workflow->transition($need, 'WF-NEED', $old, 'returned', 'return', null, 'needs.validate', 'needs.update', $reason);
            $this->logDecisionIfValidator($need, $user, 'return', $reason, $level);

            return $need->fresh();
        });

        $this->notifyRequester($need, 'returned', $reason);

        return $result;
    }

    /** Demande de complément : submitted|in_review → awaiting_completion (motif obligatoire). Acteur ≠ demandeur. */
    public function requestComplement(Need $need, string $userId, string $reason): Need
    {
        if (! in_array($need->status, ['submitted', 'in_review'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un besoin soumis ou en revue peut faire l\'objet d\'une demande de complément.']);
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de demande de complément est obligatoire.']);
        }

        $user = User::query()->findOrFail($userId);
        $this->assertCanActOnCurrentLevel($need, $user);
        $level = $need->status === 'submitted' ? 'n1' : 'n2';

        $result = DB::transaction(function () use ($need, $userId, $reason, $user, $level) {
            $old = $need->status;
            $need->update([
                'status' => 'awaiting_completion',
                'current_step' => 'awaiting_completion',
                'updated_by' => $userId,
            ]);
            $this->workflow->transition($need, 'WF-NEED', $old, 'awaiting_completion', 'request_complement', null, 'needs.validate', 'needs.update', $reason);
            $this->logDecisionIfValidator($need, $user, 'request_complement', $reason, $level);

            return $need->fresh();
        });

        $this->notifyRequester($need, 'complement', $reason);

        return $result;
    }

    /** Rejet définitif : submitted|in_review → rejected. Acteur ≠ demandeur ; motif recommandé. */
    public function reject(Need $need, string $userId, string $reason = ''): Need
    {
        if (! in_array($need->status, ['submitted', 'in_review'], true)) {
            throw ValidationException::withMessages(['status' => 'Impossible de rejeter ce besoin.']);
        }

        $user = User::query()->findOrFail($userId);
        $this->assertCanActOnCurrentLevel($need, $user);
        $level = $need->status === 'submitted' ? 'n1' : 'n2';

        $result = DB::transaction(function () use ($need, $userId, $reason, $user, $level) {
            $old = $need->status;
            $need->update([
                'status' => 'rejected',
                'current_step' => 'rejected',
                'updated_by' => $userId,
            ]);
            $this->workflow->transition($need, 'WF-NEED', $old, 'rejected', 'reject', null, 'needs.validate', null, trim($reason) ?: null);
            $this->logDecisionIfValidator($need, $user, 'reject', trim($reason) ?: null, $level);

            return $need->fresh();
        });

        $this->notifyRequester($need, 'rejected', trim($reason) ?: null);

        return $result;
    }

    /** Annulation par le demandeur avant validation : draft|submitted|in_review|returned → cancelled. */
    public function cancel(Need $need, string $userId, ?string $reason = null): Need
    {
        if (! in_array($need->status, ['draft', 'submitted', 'in_review', 'returned'], true)) {
            throw ValidationException::withMessages(['status' => 'Ce besoin ne peut plus être annulé (déjà validé, transformé ou clôturé).']);
        }

        return DB::transaction(function () use ($need, $userId, $reason) {
            $old = $need->status;
            $need->update([
                'status' => 'cancelled',
                'current_step' => 'cancelled',
                'updated_by' => $userId,
            ]);
            $this->workflow->transition($need, 'WF-NEED', $old, 'cancelled', 'cancel', null, null, null, $reason ? trim($reason) : null);

            return $need->fresh();
        });
    }

    /** Notifie le demandeur de la décision prise sur son besoin (approbation / retour / rejet). */
    private function notifyRequester(Need $need, string $decision, ?string $reason = null): void
    {
        $requester = $need->requester()->first();
        if ($requester) {
            Notification::send($requester, new NeedDecisionNotification($need->reference, $decision, $reason));
        }
    }

    /** Acteur de la dernière prise en revue (N1), pour interdire qu'il assure aussi la validation finale. */
    private function reviewerId(Need $need): ?string
    {
        return NeedValidationLog::query()
            ->where('need_id', $need->id)
            ->where('level', 'n1')
            ->where('decision', 'review')
            ->latest('validated_at')
            ->value('user_id')
            ?? StatusHistory::query()
                ->where('entity_type', class_basename($need))
                ->where('entity_id', $need->getKey())
                ->where('new_status', 'in_review')
                ->latest('changed_at')
                ->value('changed_by');
    }

    private function assertCanActOnCurrentLevel(Need $need, User $user): void
    {
        if ($need->status === 'submitted') {
            $this->validationResolver->assertCanPerformN1($need, $user);

            return;
        }

        if ($need->status === 'in_review') {
            $this->validationResolver->assertCanPerformN2($need, $user);
        }
    }

    private function logDecisionIfValidator(Need $need, User $user, string $decision, ?string $observations, string $level): void
    {
        $candidate = $this->validationResolver->findCandidateForUser($need, $user, $level);
        if ($candidate) {
            $this->validationResolver->logValidation($need, $user, $level, $decision, $candidate, $observations, request()->ip());
        }
    }

    private function notifyLevelValidators(Need $need, string $level, string $prefix): void
    {
        $users = $this->validationResolver->notifiableUsersForLevel($need, $level);
        if ($users->isEmpty()) {
            return;
        }

        $instance = $this->workflowService->findInstance($need);
        if (! $instance) {
            return;
        }

        $this->workflowService->notifyUsers(
            $users,
            $instance,
            "{$prefix} sur {$need->reference}."
        );
    }
}
