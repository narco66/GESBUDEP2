<?php

namespace App\Services\Integration;

use App\Models\Exercise;
use App\Services\Integration\BankConnectors\BankConnectorInterface;

class BankSyncService
{
    public function __construct(
        private readonly BankConnectorFactory $factory,
        private readonly BankReconciliationService $reconciliation,
        private readonly IntegrationLogService $integrationLog,
    ) {}

    /** @return array{matched: int, unmatched: int, errors: array<int, string>, transactions: int, provider: string} */
    public function sync(?Exercise $exercise = null): array
    {
        $exercise = $exercise ?? Exercise::current();
        $connector = $this->factory->make();

        $log = $this->integrationLog->log(
            $connector->provider(),
            'inbound',
            'connector_sync',
            ['driver' => config('bank.driver'), 'configured' => $connector->isConfigured()],
        );

        try {
            $from = now()->subDays(config('bank.sync_days_back', 7));
            $transactions = $connector->fetchTransactions($exercise, $from);
            $result = $this->reconciliation->reconcileTransactions($transactions, $exercise);

            $payload = array_merge($result, [
                'transactions' => count($transactions),
                'provider' => $connector->provider(),
            ]);

            $this->integrationLog->succeed($log, $payload);

            return $payload;
        } catch (\Throwable $e) {
            $this->integrationLog->fail($log, $e->getMessage());
            throw $e;
        }
    }
}
