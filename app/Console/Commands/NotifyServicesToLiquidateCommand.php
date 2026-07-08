<?php

namespace App\Console\Commands;

use App\Models\ServiceCertification;
use App\Models\User;
use App\Notifications\ServiceToLiquidateNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Rappel des SERVICES FAITS CERTIFIÉS NON LIQUIDÉS (Lot 9). Notifie le gestionnaire de l'engagement
 * lorsqu'un service fait certifié n'a donné lieu à aucune liquidation active — la dette peut être
 * liquidée. Un rappel par engagement. À planifier quotidiennement.
 */
class NotifyServicesToLiquidateCommand extends Command
{
    protected $signature = 'liquidations:notify-services-to-liquidate';

    protected $description = 'Alerte les gestionnaires des services faits certifiés non encore liquidés';

    public function handle(): int
    {
        $certifications = ServiceCertification::query()
            ->where('status', 'certified')
            ->with('commitment.manager', 'commitment.liquidations')
            ->get();

        $sent = 0;
        $seen = [];
        foreach ($certifications as $certification) {
            $commitment = $certification->commitment;
            if (! $commitment || isset($seen[$commitment->id])) {
                continue;
            }

            // Existe-t-il déjà une liquidation active (non rejetée/annulée/rectifiée) sur l'engagement ?
            $hasLiquidation = $commitment->liquidations
                ->whereNotIn('status', ['rejected', 'cancelled', 'rectified'])
                ->isNotEmpty();
            if ($hasLiquidation) {
                continue;
            }

            $manager = $commitment->manager
                ?? ($commitment->manager_id ? User::query()->find($commitment->manager_id) : null)
                ?? User::query()->find($commitment->created_by);
            if (! $manager) {
                continue;
            }

            Notification::send($manager, new ServiceToLiquidateNotification($commitment->reference, $certification->reference));
            $seen[$commitment->id] = true;
            $sent++;
        }

        $this->info("{$sent} rappel(s) de service fait à liquider envoyé(s).");

        return self::SUCCESS;
    }
}
