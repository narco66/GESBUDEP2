<?php

namespace App\Policies;

use App\Enums\NeedStatus;
use App\Models\Need;
use App\Models\User;
use App\Services\Security\OrganizationScopeService;

/**
 * Politique d'autorisation des Expressions de besoins (Lot 1). Combine, pour chaque capacité :
 *   1. la PERMISSION fine (Spatie) ;
 *   2. le PÉRIMÈTRE organisationnel (anti-IDOR) ;
 *   3. le STATUT du besoin (éditable / validé-immuable).
 */
class NeedPolicy
{
    public function __construct(private readonly OrganizationScopeService $scope) {}

    private function inScope(User $user, Need $need): bool
    {
        return $this->scope->userCanAccessNeed($need, $user);
    }

    public function view(User $user, Need $need): bool
    {
        return $user->can('needs.view') && $this->inScope($user, $need);
    }

    /** Édition directe (policy générique) : statuts éditables dans le périmètre. */
    public function update(User $user, Need $need): bool
    {
        if (! $user->can('needs.update') || ! $need->isEditable()) {
            return false;
        }

        if ($this->isOwnRecord($need, $user)) {
            return $this->inScope($user, $need);
        }

        return $user->can('needs.update-others-draft')
            && $need->status === NeedStatus::Draft->value
            && $this->inScope($user, $need);
    }

    /** Édition via le formulaire complet (Besoins\Form). */
    public function editViaForm(User $user, Need $need): bool
    {
        if (! in_array($need->status, NeedStatus::FORM_EDITABLE, true)) {
            return false;
        }

        if ($this->isOwnRecord($need, $user)) {
            return $user->can('needs.update') && $this->inScope($user, $need);
        }

        return $user->can('needs.update-others-draft')
            && $need->status === NeedStatus::Draft->value
            && $this->inScope($user, $need);
    }

    /** Suppression d'un brouillon (action explicite, soft delete). */
    public function deleteDraft(User $user, Need $need): bool
    {
        if ($need->status !== NeedStatus::Draft->value || ! $user->can('needs.delete-draft')) {
            return false;
        }

        if ($this->isOwnRecord($need, $user)) {
            return $this->inScope($user, $need);
        }

        return $user->can('needs.update-others-draft') && $this->inScope($user, $need);
    }

    public function returnForCorrection(User $user, Need $need): bool
    {
        return $user->can('needs.return-for-correction') && $this->inScope($user, $need)
            && in_array($need->status, ['submitted', 'in_review'], true);
    }

    public function correct(User $user, Need $need): bool
    {
        return $user->can('needs.correct-returned') && $this->inScope($user, $need)
            && in_array($need->status, ['returned', 'awaiting_completion'], true);
    }

    public function requestRevision(User $user, Need $need): bool
    {
        return $user->can('needs.request-revision') && $this->inScope($user, $need) && $need->isImmutable();
    }

    public function authorizeRevision(User $user, Need $need): bool
    {
        return $user->can('needs.authorize-revision') && $this->inScope($user, $need);
    }

    public function reduce(User $user, Need $need): bool
    {
        return $user->can('needs.reduce') && $this->inScope($user, $need) && $need->isImmutable();
    }

    public function createSupplement(User $user, Need $need): bool
    {
        return $user->can('needs.create-supplement') && $this->inScope($user, $need) && $need->isImmutable();
    }

    public function cancel(User $user, Need $need): bool
    {
        return $user->can('needs.cancel') && $this->inScope($user, $need);
    }

    /** Annulation directe par le demandeur (avant validation définitive). */
    public function cancelDirect(User $user, Need $need): bool
    {
        return $user->can('needs.update')
            && $this->isOwnRecord($need, $user)
            && in_array($need->status, NeedStatus::CANCELLABLE_DIRECTLY, true)
            && $this->inScope($user, $need);
    }

    /** Soumission par le demandeur (ou un supérieur habilité). */
    public function submit(User $user, Need $need): bool
    {
        if (! $user->can('needs.update') || ! $this->inScope($user, $need)) {
            return false;
        }

        if (! in_array($need->status, ['draft', 'returned', 'awaiting_completion'], true)) {
            return false;
        }

        return $this->isOwnRecord($need, $user) || $user->can('needs.update-others-draft');
    }

    public function reopen(User $user, Need $need): bool
    {
        return $user->can('needs.reopen') && $this->inScope($user, $need)
            && in_array($need->status, ['cancelled', 'closed', 'rejected'], true);
    }

    public function compareVersions(User $user, Need $need): bool
    {
        return $user->can('needs.compare-versions') && $this->inScope($user, $need);
    }

    private function isOwnRecord(Need $need, User $user): bool
    {
        return $need->requester_id === $user->id || $need->created_by === $user->id;
    }
}
