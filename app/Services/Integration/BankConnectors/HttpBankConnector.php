<?php

namespace App\Services\Integration\BankConnectors;

use App\Models\Exercise;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HttpBankConnector implements BankConnectorInterface
{
    public function provider(): string
    {
        return config('bank.provider', 'bicec');
    }

    public function isConfigured(): bool
    {
        return filled(config('bank.http.base_url')) && filled(config('bank.http.api_key'));
    }

    /**
     * @param  array{reference:string, total:float, currency?:?string, count:int, idempotency_key:string}  $order
     * @return array{provider_reference:string, status:string, reason?:string}
     */
    public function submitOrder(array $order): array
    {
        if (! $this->isConfigured()) {
            return ['provider_reference' => '', 'status' => 'rejected', 'reason' => 'Connecteur bancaire HTTP non configuré.'];
        }

        $response = Http::timeout(config('bank.http.timeout', 30))
            ->withToken(config('bank.http.api_key'))
            ->withHeaders(['Idempotency-Key' => $order['idempotency_key']])
            ->acceptJson()
            ->post(rtrim(config('bank.http.base_url'), '/').'/orders', $order);

        if (! $response->successful()) {
            Log::warning('Bank connector submit error', ['status' => $response->status(), 'body' => $response->body()]);

            return ['provider_reference' => '', 'status' => 'rejected', 'reason' => 'Erreur de transmission bancaire (HTTP '.$response->status().').'];
        }

        return [
            'provider_reference' => (string) ($response->json('provider_reference') ?? $response->json('reference') ?? ''),
            'status' => (string) ($response->json('status') ?? 'accepted'),
            'reason' => $response->json('reason'),
        ];
    }

    public function fetchTransactions(?Exercise $exercise = null, ?\DateTimeInterface $from = null): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $fromDate = $from ?? now()->subDays(config('bank.sync_days_back', 7));

        $response = Http::timeout(config('bank.http.timeout', 30))
            ->withToken(config('bank.http.api_key'))
            ->acceptJson()
            ->get(rtrim(config('bank.http.base_url'), '/').'/transactions', [
                'from' => $fromDate->format('Y-m-d'),
                'to' => now()->format('Y-m-d'),
                'exercise_id' => $exercise?->id,
            ]);

        if (! $response->successful()) {
            Log::warning('Bank connector HTTP error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return [];
        }

        $data = $response->json('data', $response->json() ?? []);

        return collect($data)->map(fn ($row) => [
            'bank_reference' => (string) ($row['bank_reference'] ?? $row['reference'] ?? ''),
            'amount' => (float) ($row['amount'] ?? 0),
            'value_date' => $row['value_date'] ?? $row['date'] ?? null,
            'label' => $row['label'] ?? $row['description'] ?? null,
        ])->filter(fn ($tx) => $tx['bank_reference'] !== '')->values()->all();
    }
}
