<?php

namespace App\Console\Commands;

use App\Services\Integration\BankSyncService;
use Illuminate\Console\Command;

class SyncBankStatements extends Command
{
    protected $signature = 'bank:sync';

    protected $description = 'Synchroniser les transactions bancaires et rapprocher les paiements';

    public function handle(BankSyncService $service): int
    {
        $this->info('Synchronisation connecteur bancaire…');

        $result = $service->sync();

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Fournisseur', $result['provider']],
                ['Transactions reçues', $result['transactions']],
                ['Rapprochés', $result['matched']],
                ['Non trouvés', $result['unmatched']],
            ]
        );

        if ($result['errors']) {
            foreach ($result['errors'] as $err) {
                $this->warn($err);
            }
        }

        return self::SUCCESS;
    }
}
