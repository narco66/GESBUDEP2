<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\ThirdPartyDocumentsExpiringNotification;
use App\Services\ThirdParty\ThirdPartyDocumentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Rappel des PIÈCES DE TIERS EXPIRÉES / BIENTÔT EXPIRÉES (Lot 9). Recalcule d'abord les statuts
 * documentaires, puis notifie les gestionnaires du référentiel (permission tiers.documents.manage). À
 * planifier quotidiennement.
 */
class NotifyThirdPartyDocumentsExpiringCommand extends Command
{
    protected $signature = 'tiers:notify-expiring-documents';

    protected $description = 'Alerte les gestionnaires des pièces de tiers expirées ou proches de l\'expiration';

    public function handle(ThirdPartyDocumentService $documents): int
    {
        $documents->refreshStatuses();
        $expiring = $documents->expiringSoon()->count();
        $expired = $documents->expired()->count();

        if ($expiring === 0 && $expired === 0) {
            $this->info('Aucune pièce de tiers à renouveler.');

            return self::SUCCESS;
        }

        $managers = User::query()->where('status', 'active')->permission('tiers.documents.manage')->get();
        if ($managers->isEmpty()) {
            $this->warn('Aucun gestionnaire de tiers à notifier.');

            return self::SUCCESS;
        }

        Notification::send($managers, new ThirdPartyDocumentsExpiringNotification($expiring, $expired));
        $this->info("{$managers->count()} gestionnaire(s) notifié(s) — {$expired} expirée(s), {$expiring} bientôt.");

        return self::SUCCESS;
    }
}
