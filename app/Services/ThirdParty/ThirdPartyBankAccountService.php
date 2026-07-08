<?php

namespace App\Services\ThirdParty;

use App\Models\BankAccountChange;
use App\Models\ThirdParty;
use App\Models\ThirdPartyBankAccount;
use App\Services\Expenditure\BankAccountChangeService;
use App\Services\Workflow\SodService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gestion des coordonnées bancaires d'un tiers (Lot 3) : ajout, workflow de validation (SoD
 * validateur ≠ créateur), désignation du compte principal et modification contrôlée (déléguée à
 * BankAccountChangeService). Les coordonnées ne sont jamais modifiées directement depuis un maillon de
 * la chaîne de la dépense — le modèle fige les identifiants d'un compte validé.
 */
class ThirdPartyBankAccountService
{
    public function __construct(
        private readonly SodService $sod,
        private readonly BankAccountChangeService $changes,
    ) {}

    /** Ajoute un compte bancaire (en attente de validation). Désigne le principal si demandé/premier. */
    public function add(ThirdParty $tp, array $data, string $userId): ThirdPartyBankAccount
    {
        if (empty($data['iban_or_account'])) {
            throw ValidationException::withMessages(['iban_or_account' => 'La coordonnée bancaire (IBAN/numéro) est obligatoire.']);
        }

        return DB::transaction(function () use ($tp, $data, $userId) {
            $isFirst = $tp->bankAccounts()->count() === 0;
            $primary = (bool) ($data['is_primary'] ?? $isFirst);
            if ($primary) {
                $tp->bankAccounts()->update(['is_primary' => false]);
            }

            return ThirdPartyBankAccount::query()->create(array_merge($data, [
                'third_party_id' => $tp->id,
                'status' => 'pending',
                'is_primary' => $primary,
                'created_by' => $userId,
            ]));
        });
    }

    /**
     * Valide un compte bancaire (contrôle indépendant). SoD : le validateur ne peut pas être le
     * créateur du compte. Le compte devient exploitable pour les règlements.
     */
    public function validate(ThirdPartyBankAccount $account, string $userId): ThirdPartyBankAccount
    {
        if ($account->status === 'active') {
            throw ValidationException::withMessages(['status' => 'Ce compte est déjà validé.']);
        }
        $this->sod->assertDistinctActor($account->created_by, $userId, 'la validation des coordonnées bancaires');

        $account->update([
            'status' => 'active',
            'verified_by' => $userId,
            'verified_at' => now(),
        ]);

        return $account->fresh();
    }

    /** Désigne un compte comme principal (les autres cessent de l'être). */
    public function setPrimary(ThirdPartyBankAccount $account, string $userId): ThirdPartyBankAccount
    {
        return DB::transaction(function () use ($account) {
            ThirdPartyBankAccount::query()->where('third_party_id', $account->third_party_id)->update(['is_primary' => false]);
            $account->update(['is_primary' => true]);

            return $account->fresh();
        });
    }

    /** Demande de modification contrôlée des coordonnées (déléguée au workflow renforcé). */
    public function requestChange(ThirdPartyBankAccount $account, string $newValue, string $justification, string $userId): BankAccountChange
    {
        return $this->changes->request($account, $newValue, $justification, $userId);
    }

    /** Approbation de la modification (SoD approbateur ≠ demandeur ; remet le compte en vérification). */
    public function approveChange(BankAccountChange $change, string $userId): BankAccountChange
    {
        return $this->changes->approve($change, $userId);
    }
}
