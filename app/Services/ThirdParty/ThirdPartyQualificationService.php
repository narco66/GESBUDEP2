<?php

namespace App\Services\ThirdParty;

use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\ThirdPartyDecisionNotification;
use App\Services\Workflow\SodService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Workflow de QUALIFICATION d'un tiers (Lot 2) : brouillon → en vérification → qualifié → validé. Les
 * contrôles (identité, juridique, fiscal, bancaire, documentaire, doublons) sont évalués ; la
 * validation applique la séparation des fonctions (validateur ≠ auteur). Un tiers non validé/bloqué
 * n'est pas éligible aux opérations (voir ThirdPartyService::assertEligible).
 */
class ThirdPartyQualificationService
{
    public function __construct(private readonly SodService $sod) {}

    /** Soumet un tiers préparé au circuit de vérification. */
    public function submit(ThirdParty $tp, string $userId): ThirdParty
    {
        if (! in_array($tp->status, ['draft', 'incomplete', 'awaiting_completion', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'Le tiers doit être en préparation pour être soumis.']);
        }
        $tp->update(['status' => 'in_verification']);

        return $tp->fresh();
    }

    /**
     * Qualifie le tiers après contrôles minimaux (identité + coordonnées). SoD : le qualificateur ne
     * peut pas être l'auteur du tiers.
     */
    public function qualify(ThirdParty $tp, string $userId): ThirdParty
    {
        if (! in_array($tp->status, ['in_verification', 'awaiting_completion'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un tiers en vérification peut être qualifié.']);
        }
        $this->assertQualifiable($tp);
        $this->sod->assertDistinctActor($tp->created_by, $userId, 'la qualification');

        $result = DB::transaction(function () use ($tp) {
            $tp->update(['status' => 'qualified']);

            return $tp->fresh();
        });
        $this->notifyAuthor($result, 'qualified');

        return $result;
    }

    /** Validation finale du tiers (le rend pleinement opposable). SoD : le validateur ≠ auteur. */
    public function validate(ThirdParty $tp, string $userId): ThirdParty
    {
        if (! in_array($tp->status, ['qualified', 'in_verification'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un tiers qualifié peut être validé.']);
        }
        $this->assertQualifiable($tp);
        $this->sod->assertDistinctActor($tp->created_by, $userId, 'la validation');

        $result = DB::transaction(function () use ($tp, $userId) {
            $tp->update(['status' => 'validated', 'validated_by' => $userId, 'validated_at' => now()]);

            return $tp->fresh();
        });
        $this->notifyAuthor($result, 'validated');

        return $result;
    }

    /** Demande de complément (motivée) : le dossier repart à l'auteur. */
    public function requestCompletion(ThirdParty $tp, string $userId, string $reason): ThirdParty
    {
        if (! in_array($tp->status, ['in_verification', 'qualified'], true)) {
            throw ValidationException::withMessages(['status' => 'Le tiers doit être en cours de vérification.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif est obligatoire.']);
        }
        $tp->update(['status' => 'awaiting_completion', 'notes' => $reason]);
        $this->notifyAuthor($tp->fresh(), 'completion', $reason);

        return $tp->fresh();
    }

    /** Rejet définitif (motivé) de la qualification. SoD : l'acteur ≠ auteur. */
    public function reject(ThirdParty $tp, string $userId, string $reason): ThirdParty
    {
        if (in_array($tp->status, ['validated', 'active', 'archived'], true)) {
            throw ValidationException::withMessages(['status' => 'Ce tiers ne peut plus être rejeté dans son état actuel.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de rejet est obligatoire.']);
        }
        $this->sod->assertDistinctActor($tp->created_by, $userId, 'le rejet');

        $tp->update(['status' => 'rejected', 'notes' => $reason]);
        $this->notifyAuthor($tp->fresh(), 'rejected', $reason);

        return $tp->fresh();
    }

    /**
     * Résultats des contrôles de qualification (checklist non bloquante pour l'écran).
     *
     * @return array<int, array{code:string, label:string, ok:bool}>
     */
    public function checks(ThirdParty $tp): array
    {
        $tp->loadMissing('bankAccounts', 'taxProfile', 'contacts');
        $isPerson = (bool) $tp->is_person;

        return [
            ['code' => 'identity', 'label' => 'Identité (code, dénomination)', 'ok' => $tp->code && ($isPerson ? ($tp->first_name || $tp->last_name) : $tp->legal_name)],
            ['code' => 'legal', 'label' => 'Données juridiques', 'ok' => (bool) ($isPerson ? true : ($tp->legal_form || $tp->registration_no))],
            ['code' => 'fiscal', 'label' => 'Identifiant / profil fiscal', 'ok' => (bool) ($tp->tax_id || $tp->taxProfile)],
            ['code' => 'contact', 'label' => 'Coordonnées de contact', 'ok' => (bool) ($tp->phone || $tp->email || $tp->contacts->isNotEmpty())],
            ['code' => 'bank', 'label' => 'Compte bancaire', 'ok' => $tp->bankAccounts->isNotEmpty()],
        ];
    }

    /** Contrôle minimal bloquant à la qualification/validation : identité + au moins une coordonnée. */
    private function assertQualifiable(ThirdParty $tp): void
    {
        $identity = $tp->code && ($tp->is_person ? ($tp->first_name || $tp->last_name) : $tp->legal_name);
        if (! $identity) {
            throw ValidationException::withMessages(['identity' => 'Identité incomplète : dénomination/nom requis.']);
        }
        if (! $tp->phone && ! $tp->email && $tp->contacts()->count() === 0) {
            throw ValidationException::withMessages(['contact' => 'Au moins une coordonnée de contact est requise.']);
        }
    }

    private function notifyAuthor(ThirdParty $tp, string $decision, ?string $reason = null): void
    {
        $author = $tp->created_by ? User::query()->find($tp->created_by) : null;
        if ($author) {
            Notification::send($author, new ThirdPartyDecisionNotification($tp->code, $tp->displayName(), $decision, $reason));
        }
    }
}
