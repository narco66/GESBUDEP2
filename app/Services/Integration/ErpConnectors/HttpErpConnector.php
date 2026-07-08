<?php

namespace App\Services\Integration\ErpConnectors;

use App\Models\Exercise;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HttpErpConnector implements ErpConnectorInterface
{
    public function provider(): string
    {
        return config('erp.provider', 'sage');
    }

    public function isConfigured(): bool
    {
        return filled(config('erp.http.base_url')) && filled(config('erp.http.api_key'));
    }

    public function fetchPartners(?Exercise $exercise = null): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $response = Http::timeout(config('erp.http.timeout', 30))
            ->withToken(config('erp.http.api_key'))
            ->acceptJson()
            ->get(rtrim(config('erp.http.base_url'), '/').'/partners');

        if (! $response->successful()) {
            Log::warning('ERP fetch partners failed', ['status' => $response->status()]);

            return [];
        }

        $data = $response->json('data', $response->json() ?? []);

        return collect($data)->map(fn ($row) => [
            'code' => (string) ($row['code'] ?? ''),
            'legal_name' => (string) ($row['legal_name'] ?? $row['name'] ?? ''),
            'tax_id' => $row['tax_id'] ?? null,
        ])->filter(fn ($p) => $p['code'] !== '')->values()->all();
    }

    public function pushAccountingEntries(array $entries): array
    {
        if (! $this->isConfigured() || $entries === []) {
            return ['accepted' => 0, 'rejected' => count($entries)];
        }

        $response = Http::timeout(config('erp.http.timeout', 30))
            ->withToken(config('erp.http.api_key'))
            ->acceptJson()
            ->post(rtrim(config('erp.http.base_url'), '/').'/accounting-entries', [
                'entries' => $entries,
            ]);

        if (! $response->successful()) {
            Log::warning('ERP push entries failed', ['status' => $response->status()]);

            return ['accepted' => 0, 'rejected' => count($entries)];
        }

        return [
            'accepted' => (int) ($response->json('accepted') ?? count($entries)),
            'rejected' => (int) ($response->json('rejected') ?? 0),
        ];
    }
}
