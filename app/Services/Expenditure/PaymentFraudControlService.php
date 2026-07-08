<?php

namespace App\Services\Expenditure;

use App\Models\BankAccountChange;
use App\Models\PaymentOrder;
use App\Models\ThirdPartyBankAccount;

/**
 * Contrôle anti-fraude du paiement (Lot 3). Analyse un décaissement au regard du bénéficiaire, de ses
 * coordonnées bancaires et de l'historique, et produit une liste d'alertes CLASSÉES par gravité
 * (low | medium | high | critical). Les alertes CRITIQUES bloquent le paiement jusqu'à décision
 * formelle. Aucun décaissement n'est modifié ici : service de lecture/analyse.
 */
class PaymentFraudControlService
{
    /** Nombre de jours en deçà duquel une modification de compte est jugée « récente ». */
    private const RECENT_DAYS = 7;

    /**
     * @return array<int, array{code:string, severity:string, message:string}>
     */
    public function analyze(PaymentOrder $order, float $amount, ?ThirdPartyBankAccount $account = null, ?string $excludePaymentId = null): array
    {
        $order->loadMissing('liquidation.commitment.thirdParty');
        $thirdParty = $order->liquidation?->commitment?->thirdParty;
        $alerts = [];

        // Bénéficiaire bloqué / inactif / non validé → critique.
        if (! $thirdParty || ! $thirdParty->isEligible()) {
            $alerts[] = ['code' => 'beneficiary_blocked', 'severity' => 'critical', 'message' => 'Bénéficiaire inactif, bloqué ou non validé.'];
        }

        if ($account) {
            // Le compte doit appartenir au bénéficiaire → critique sinon.
            if ($thirdParty && (string) $account->third_party_id !== (string) $thirdParty->id) {
                $alerts[] = ['code' => 'account_mismatch', 'severity' => 'critical', 'message' => 'Le compte bancaire n\'appartient pas au bénéficiaire.'];
            }

            // Compte non validé au référentiel → élevé.
            if (! in_array($account->status, ['active', 'verified'], true)) {
                $alerts[] = ['code' => 'account_unverified', 'severity' => 'high', 'message' => 'Coordonnées bancaires non validées au référentiel des tiers.'];
            }

            // Compte partagé par plusieurs tiers (mule potentielle) → critique.
            $sharedBy = ThirdPartyBankAccount::query()
                ->where('iban_or_account', $account->iban_or_account)
                ->distinct()->count('third_party_id');
            if ($sharedBy > 1) {
                $alerts[] = ['code' => 'account_shared', 'severity' => 'critical', 'message' => 'Compte bancaire partagé par plusieurs tiers.'];
            }

            // Compte récemment modifié (changement approuvé récent ou compte mis à jour récemment) → élevé.
            $recentChange = BankAccountChange::query()
                ->where('third_party_bank_account_id', $account->id)
                ->where('status', 'approved')
                ->where('approved_at', '>=', now()->subDays(self::RECENT_DAYS))
                ->exists();
            if ($recentChange || ($account->verified_at === null && $account->status === 'pending')) {
                $alerts[] = ['code' => 'account_recently_modified', 'severity' => 'high', 'message' => 'Coordonnées bancaires récemment modifiées ou non re-vérifiées.'];
            }
        } else {
            $alerts[] = ['code' => 'account_missing', 'severity' => 'high', 'message' => 'Aucune coordonnée bancaire sélectionnée pour le règlement.'];
        }

        // Double paiement : un paiement actif du même ordonnancement porte déjà exactement ce montant.
        $duplicate = $order->payments()
            ->when($excludePaymentId, fn ($q) => $q->whereKeyNot($excludePaymentId))
            ->whereIn('status', ['executed', 'reconciled', 'partially_executed', 'paid', 'transmitted', 'signed', 'validated'])
            ->whereRaw('abs(amount - ?) < 0.01', [$amount])
            ->exists();
        if ($duplicate) {
            $alerts[] = ['code' => 'duplicate_payment', 'severity' => 'critical', 'message' => 'Un paiement du même montant existe déjà pour cet ordonnancement (double paiement).'];
        }

        // Fractionnement : plusieurs décaissements sur le même ordonnancement dans les dernières 24 h → moyen.
        $recentCount = $order->payments()
            ->when($excludePaymentId, fn ($q) => $q->whereKeyNot($excludePaymentId))
            ->whereIn('status', ['executed', 'reconciled', 'partially_executed', 'paid', 'transmitted', 'signed', 'validated', 'submitted', 'draft'])
            ->where('created_at', '>=', now()->subDay())
            ->count();
        if ($recentCount >= 3) {
            $alerts[] = ['code' => 'possible_split', 'severity' => 'medium', 'message' => 'Fractionnement possible : plusieurs paiements récents sur cet ordonnancement.'];
        }

        return $alerts;
    }

    /** @param array<int, array{severity:string}> $alerts */
    public function hasCritical(array $alerts): bool
    {
        foreach ($alerts as $alert) {
            if (($alert['severity'] ?? null) === 'critical') {
                return true;
            }
        }

        return false;
    }
}
