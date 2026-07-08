<?php

namespace App\Services\Expenditure;

use App\Models\PayerAccount;
use Illuminate\Validation\ValidationException;

/**
 * Gestion de la disponibilité de TRÉSORERIE (Lot 4). Distincte de la disponibilité BUDGÉTAIRE (grand
 * livre) : un crédit budgétaire ne garantit pas des fonds sur le compte payeur. Ce service calcule la
 * trésorerie réellement mobilisable d'un compte payeur (solde disponible − décaissements déjà engagés
 * mais non exécutés), contrôle l'usage du compte (statut, devise, plafond) et débite à l'exécution.
 */
class TreasuryService
{
    /** Statuts de paiement qui « engagent » la trésorerie d'un compte payeur sans l'avoir encore débitée. */
    private const ENGAGED = [
        'scheduled', 'awaiting_treasury', 'validated', 'signed', 'ready_to_transmit',
        'transmitted', 'received_by_bank', 'in_bank_processing',
    ];

    /**
     * Trésorerie réellement mobilisable d'un compte payeur : solde disponible − décaissements déjà
     * engagés (programmés/validés/signés/transmis) mais non encore exécutés.
     */
    public function availableBalance(PayerAccount $account, ?string $excludePaymentId = null): float
    {
        $engaged = (float) $account->payments()
            ->whereIn('status', self::ENGAGED)
            ->when($excludePaymentId, fn ($q) => $q->whereKeyNot($excludePaymentId))
            ->sum('amount');

        return round((float) $account->available_balance - $engaged, 4);
    }

    /** Le compte payeur est-il utilisable pour ce décaissement (actif, devise compatible, plafond) ? */
    public function assertUsable(PayerAccount $account, float $amount, ?string $currencyId = null): void
    {
        if ($account->status !== 'active') {
            throw ValidationException::withMessages(['payer_account' => 'Le compte payeur est inactif ou clôturé.']);
        }
        if ($currencyId !== null && $account->currency_id !== null && (string) $account->currency_id !== (string) $currencyId) {
            throw ValidationException::withMessages(['payer_account' => 'La devise du paiement est incompatible avec celle du compte payeur.']);
        }
        if ($account->ceiling_per_payment !== null && $amount > (float) $account->ceiling_per_payment + 0.0001) {
            throw ValidationException::withMessages(['payer_account' => 'Le montant dépasse le plafond par décaissement du compte payeur.']);
        }
    }

    /** La trésorerie mobilisable du compte couvre-t-elle le montant ? */
    public function hasSufficientTreasury(PayerAccount $account, float $amount, ?string $excludePaymentId = null): bool
    {
        return $this->availableBalance($account, $excludePaymentId) + 0.0001 >= $amount;
    }

    /** Contrôle bloquant de trésorerie (utilisé à l'exécution : le décaissement doit être couvert). */
    public function assertSufficientTreasury(PayerAccount $account, float $amount, ?string $excludePaymentId = null): void
    {
        if (! $this->hasSufficientTreasury($account, $amount, $excludePaymentId)) {
            throw ValidationException::withMessages([
                'treasury' => 'Trésorerie insuffisante sur le compte payeur (disponible : '
                    .number_format($this->availableBalance($account, $excludePaymentId), 0, ',', ' ').' FCFA).',
            ]);
        }
    }

    /** Débite le compte payeur (solde comptable + disponible) lors de l'exécution effective du règlement. */
    public function debit(PayerAccount $account, float $amount): void
    {
        $account->update([
            'book_balance' => round((float) $account->book_balance - $amount, 4),
            'available_balance' => round((float) $account->available_balance - $amount, 4),
        ]);
    }
}
