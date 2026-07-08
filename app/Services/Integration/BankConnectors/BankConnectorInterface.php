<?php

namespace App\Services\Integration\BankConnectors;

use App\Models\Exercise;
use App\Models\Payment;

interface BankConnectorInterface
{
    /** @return array<int, array{bank_reference: string, amount: float, value_date?: string, label?: string}> */
    public function fetchTransactions(?Exercise $exercise = null, ?\DateTimeInterface $from = null): array;

    /**
     * Transmet un ordre/lot bancaire (virements) à la banque et renvoie son acceptation ou son rejet.
     *
     * @param  array{reference:string, total:float, currency?:?string, count:int, idempotency_key:string}  $order
     * @return array{provider_reference:string, status:string, reason?:string} status: accepted | rejected
     */
    public function submitOrder(array $order): array;

    public function provider(): string;

    public function isConfigured(): bool;
}
