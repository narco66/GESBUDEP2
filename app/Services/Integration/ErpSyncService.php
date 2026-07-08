<?php

namespace App\Services\Integration;

use App\Models\Exercise;
use App\Models\Payment;
use App\Models\ThirdParty;

class ErpSyncService
{
    public function __construct(
        private readonly ErpConnectorFactory $factory,
        private readonly IntegrationLogService $integrationLog,
    ) {}

    /** @return array{imported: int, updated: int, provider: string} */
    public function importPartners(?Exercise $exercise = null): array
    {
        $connector = $this->factory->make();
        $log = $this->integrationLog->log($connector->provider(), 'inbound', 'partners_import');

        try {
            $partners = $connector->fetchPartners($exercise);
            $imported = 0;
            $updated = 0;

            foreach ($partners as $row) {
                $existing = ThirdParty::query()->where('code', $row['code'])->exists();
                ThirdParty::query()->updateOrCreate(
                    ['code' => $row['code']],
                    [
                        'legal_name' => $row['legal_name'],
                        'tax_id' => $row['tax_id'] ?? null,
                        'status' => 'active',
                        'type' => 'supplier',
                    ]
                );
                $existing ? $updated++ : $imported++;
            }

            $result = compact('imported', 'updated') + ['provider' => $connector->provider()];
            $this->integrationLog->succeed($log, $result);

            return $result;
        } catch (\Throwable $e) {
            $this->integrationLog->fail($log, $e->getMessage());
            throw $e;
        }
    }

    /** @return array{exported: int, accepted: int, rejected: int, provider: string} */
    public function exportPayments(?Exercise $exercise = null): array
    {
        if (! config('erp.export.payments', true)) {
            return ['exported' => 0, 'accepted' => 0, 'rejected' => 0, 'provider' => config('erp.provider')];
        }

        $exercise = $exercise ?? Exercise::current();
        $connector = $this->factory->make();

        $log = $this->integrationLog->log($connector->provider(), 'outbound', 'payments_export');

        try {
            $query = Payment::query()->whereIn('status', ['executed', 'reconciled']);
            if ($exercise) {
                $query->where('exercise_id', $exercise->id);
            }

            $entries = $query->get()->map(fn (Payment $p) => [
                'reference' => $p->reference,
                'amount' => (float) $p->amount,
                'date' => $p->payment_date?->format('Y-m-d') ?? now()->toDateString(),
                'account_code' => '512000',
                'label' => 'Paiement '.$p->reference,
                'bank_reference' => $p->bank_reference,
            ])->all();

            $push = $connector->pushAccountingEntries($entries);
            $result = [
                'exported' => count($entries),
                'accepted' => $push['accepted'],
                'rejected' => $push['rejected'],
                'provider' => $connector->provider(),
            ];

            $this->integrationLog->succeed($log, $result);

            return $result;
        } catch (\Throwable $e) {
            $this->integrationLog->fail($log, $e->getMessage());
            throw $e;
        }
    }

    /** @return array{partners: array, payments: array} */
    public function syncAll(?Exercise $exercise = null): array
    {
        return [
            'partners' => $this->importPartners($exercise),
            'payments' => $this->exportPayments($exercise),
        ];
    }

    /** @param  array<int, array{code: string, legal_name: string, tax_id?: string}>  $partners */
    public function handleInboundPartners(array $partners): array
    {
        $log = $this->integrationLog->log(config('erp.provider', 'erp'), 'inbound', 'webhook.partners', $partners);
        $imported = 0;

        foreach ($partners as $row) {
            if (empty($row['code'])) {
                continue;
            }
            ThirdParty::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'legal_name' => $row['legal_name'] ?? $row['code'],
                    'tax_id' => $row['tax_id'] ?? null,
                    'status' => 'active',
                    'type' => 'supplier',
                ]
            );
            $imported++;
        }

        $result = ['imported' => $imported];
        $this->integrationLog->succeed($log, $result);

        return $result;
    }
}
