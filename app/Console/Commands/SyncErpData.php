<?php

namespace App\Console\Commands;

use App\Services\Integration\ErpSyncService;
use Illuminate\Console\Command;

class SyncErpData extends Command
{
    protected $signature = 'erp:sync {--partners : Importer les tiers} {--payments : Exporter les paiements}';

    protected $description = 'Synchroniser les données avec l\'ERP (tiers, écritures comptables)';

    public function handle(ErpSyncService $service): int
    {
        $partnersOnly = $this->option('partners');
        $paymentsOnly = $this->option('payments');
        $all = ! $partnersOnly && ! $paymentsOnly;

        if ($all || $partnersOnly) {
            $p = $service->importPartners();
            $this->info("Tiers : {$p['imported']} créés, {$p['updated']} mis à jour.");
        }

        if ($all || $paymentsOnly) {
            $pay = $service->exportPayments();
            $this->info("Paiements : {$pay['exported']} exportés, {$pay['accepted']} acceptés par l'ERP.");
        }

        return self::SUCCESS;
    }
}
