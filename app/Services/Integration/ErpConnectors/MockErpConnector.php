<?php

namespace App\Services\Integration\ErpConnectors;

use App\Models\Exercise;
use App\Models\ThirdParty;

class MockErpConnector implements ErpConnectorInterface
{
    public function provider(): string
    {
        return config('erp.provider', 'sage');
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function fetchPartners(?Exercise $exercise = null): array
    {
        return ThirdParty::query()
            ->where('status', 'active')
            ->orderBy('code')
            ->get(['code', 'legal_name', 'tax_id'])
            ->map(fn (ThirdParty $p) => [
                'code' => $p->code,
                'legal_name' => $p->legal_name,
                'tax_id' => $p->tax_id,
            ])
            ->all();
    }

    public function pushAccountingEntries(array $entries): array
    {
        return ['accepted' => count($entries), 'rejected' => 0];
    }
}
