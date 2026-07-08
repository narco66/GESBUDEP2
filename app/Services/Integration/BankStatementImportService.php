<?php

namespace App\Services\Integration;

use App\Models\Exercise;
use App\Services\Expenditure\PaymentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class BankStatementImportService
{
    public function __construct(
        private readonly IntegrationLogService $integrationLog,
        private readonly BankReconciliationService $reconciliation,
    ) {}

    /** @return array{matched: int, unmatched: int, errors: array<int, string>} */
    public function import(UploadedFile $file, ?Exercise $exercise = null): array
    {
        $exercise = $exercise ?? Exercise::current();
        $log = $this->integrationLog->log('bank', 'inbound', 'statement_import', [
            'filename' => $file->getClientOriginalName(),
        ], $file->getClientOriginalName());

        try {
            $handle = fopen($file->getRealPath(), 'r');
            fgetcsv($handle);
            $transactions = [];

            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) < 2) {
                    continue;
                }
                $bankRef = trim($row[0] ?? '');
                if ($bankRef === '') {
                    continue;
                }
                $transactions[] = [
                    'bank_reference' => $bankRef,
                    'amount' => (float) str_replace([' ', ','], ['', '.'], $row[1] ?? '0'),
                ];
            }
            fclose($handle);

            $result = $this->reconciliation->reconcileTransactions($transactions, $exercise);
            $this->integrationLog->succeed($log, $result);
        } catch (\Throwable $e) {
            $this->integrationLog->fail($log, $e->getMessage());
            throw $e;
        }

        return $result;
    }
}
