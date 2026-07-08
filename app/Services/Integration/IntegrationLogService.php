<?php

namespace App\Services\Integration;

use App\Models\IntegrationLog;

class IntegrationLogService
{
    public function log(
        string $provider,
        string $direction,
        string $eventType,
        ?array $payload = null,
        ?string $reference = null,
    ): IntegrationLog {
        return IntegrationLog::query()->create([
            'provider' => $provider,
            'direction' => $direction,
            'event_type' => $eventType,
            'status' => 'pending',
            'reference' => $reference,
            'payload' => $payload,
        ]);
    }

    public function succeed(IntegrationLog $log, ?array $response = null): IntegrationLog
    {
        $log->update([
            'status' => 'success',
            'response' => $response,
            'processed_at' => now(),
        ]);

        return $log->fresh();
    }

    public function fail(IntegrationLog $log, string $message, ?array $response = null): IntegrationLog
    {
        $log->update([
            'status' => 'failed',
            'error_message' => $message,
            'response' => $response,
            'processed_at' => now(),
        ]);

        return $log->fresh();
    }
}
