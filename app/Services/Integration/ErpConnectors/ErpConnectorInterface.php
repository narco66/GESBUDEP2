<?php

namespace App\Services\Integration\ErpConnectors;

use App\Models\Exercise;

interface ErpConnectorInterface
{
    public function provider(): string;

    public function isConfigured(): bool;

    /** @return array<int, array{code: string, legal_name: string, tax_id?: string}> */
    public function fetchPartners(?Exercise $exercise = null): array;

    /**
     * @param  array<int, array{reference: string, amount: float, date: string, account_code?: string, label?: string}>  $entries
     * @return array{accepted: int, rejected: int}
     */
    public function pushAccountingEntries(array $entries): array;
}
