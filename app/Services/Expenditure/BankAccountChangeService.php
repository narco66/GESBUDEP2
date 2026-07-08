<?php

namespace App\Services\Expenditure;

use App\Models\BankAccountChange;
use App\Models\ThirdPartyBankAccount;
use App\Services\Workflow\SodService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Workflow renforcé de modification des coordonnées bancaires d'un tiers (Lot 3) : toute modification
 * passe par une demande contrôlée (SoD demandeur ≠ approbateur), avec justificatif, historisation et
 * date d'effet. À l'approbation, la nouvelle valeur est appliquée et le compte REPART en vérification
 * (statut « pending ») — ce qui nourrit l'alerte anti-fraude « compte récemment modifié ».
 */
class BankAccountChangeService
{
    public function __construct(private readonly SodService $sod) {}

    /** Enregistre une demande de modification des coordonnées bancaires (ancienne → nouvelle valeur). */
    public function request(ThirdPartyBankAccount $account, string $newValue, string $justification, string $userId): BankAccountChange
    {
        $newValue = trim($newValue);
        if ($newValue === '' || $newValue === (string) $account->iban_or_account) {
            throw ValidationException::withMessages(['new_value' => 'La nouvelle coordonnée bancaire est invalide ou identique.']);
        }
        if (trim($justification) === '') {
            throw ValidationException::withMessages(['justification' => 'Un justificatif est obligatoire pour modifier des coordonnées bancaires.']);
        }

        return BankAccountChange::query()->create([
            'third_party_id' => $account->third_party_id,
            'third_party_bank_account_id' => $account->id,
            'field' => 'iban_or_account',
            'old_value' => $account->iban_or_account,
            'new_value' => $newValue,
            'justification' => $justification,
            'status' => 'requested',
            'requested_by' => $userId,
            'requested_at' => now(),
        ]);
    }

    /**
     * Approuve et applique la modification (contrôle indépendant). SoD : l'approbateur ne peut pas être
     * le demandeur. Le compte est mis à jour et REMIS en vérification (statut pending, verified_at nul).
     */
    public function approve(BankAccountChange $change, string $userId): BankAccountChange
    {
        if ($change->status !== 'requested') {
            throw ValidationException::withMessages(['status' => 'Cette demande de modification a déjà été traitée.']);
        }
        $this->sod->assertDistinctActor($change->requested_by, $userId, 'l\'approbation de la modification bancaire');

        return DB::transaction(function () use ($change, $userId) {
            $account = ThirdPartyBankAccount::query()->find($change->third_party_bank_account_id);
            if ($account) {
                // Remet d'abord le compte en vérification (déverrouille), PUIS applique la nouvelle
                // coordonnée : la garde d'immuabilité n'autorise le changement que par ce circuit contrôlé.
                $account->update(['status' => 'pending', 'verified_at' => null, 'verified_by' => null]);
                $account->update(['iban_or_account' => $change->new_value]);
            }

            $change->update([
                'status' => 'approved',
                'approved_by' => $userId,
                'approved_at' => now(),
                'effective_date' => now()->toDateString(),
            ]);

            return $change->fresh();
        });
    }
}
