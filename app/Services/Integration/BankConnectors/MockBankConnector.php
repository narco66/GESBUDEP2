<?php

namespace App\Services\Integration\BankConnectors;

use App\Models\Exercise;
use App\Models\Payment;

class MockBankConnector implements BankConnectorInterface
{
    public function provider(): string
    {
        return config('bank.provider', 'bicec');
    }

    public function isConfigured(): bool
    {
        return true;
    }

    /**
     * Simulation de transmission bancaire : accepte par défaut, ou rejette si
     * `config('bank.mock_force_status') === 'rejected'` (pour tester le cycle de rejet). La référence
     * fournisseur est dérivée de la clé d'idempotence (déterministe).
     *
     * @param  array{reference:string, total:float, currency?:?string, count:int, idempotency_key:string}  $order
     * @return array{provider_reference:string, status:string, reason?:string}
     */
    public function submitOrder(array $order): array
    {
        $providerRef = 'BNK-'.strtoupper(substr(hash('sha256', $order['idempotency_key'] ?? $order['reference']), 0, 12));

        if (config('bank.mock_force_status') === 'rejected') {
            return ['provider_reference' => $providerRef, 'status' => 'rejected', 'reason' => 'Ordre rejeté par la banque (simulation).'];
        }

        return ['provider_reference' => $providerRef, 'status' => 'accepted'];
    }

    public function fetchTransactions(?Exercise $exercise = null, ?\DateTimeInterface $from = null): array
    {
        $query = Payment::query()
            ->where('status', 'executed')
            ->whereNotNull('bank_reference');

        if ($exercise) {
            $query->where('exercise_id', $exercise->id);
        }

        if ($from) {
            $query->where('payment_date', '>=', $from->format('Y-m-d'));
        }

        return $query->get()->map(fn (Payment $p) => [
            'bank_reference' => $p->bank_reference,
            'amount' => (float) $p->amount,
            'value_date' => $p->payment_date?->format('Y-m-d'),
            'label' => $p->reference,
        ])->all();
    }
}
