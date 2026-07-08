<?php

namespace App\Console\Commands;

use App\Models\ActingAssignment;
use App\Models\Delegation;
use App\Models\User;
use App\Notifications\DelegationsExpiringNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Rappel des DÉLÉGATIONS et PRISES DE FONCTION (intérims/suppléances) proches de leur échéance (Lot 9).
 * Notifie les gestionnaires des habilitations (permission delegations.manage) afin d'organiser le
 * renouvellement ou la clôture. À planifier quotidiennement.
 */
class NotifyExpiringDelegationsCommand extends Command
{
    protected $signature = 'habilitations:notify-expiring-delegations {--days=14}';

    protected $description = 'Alerte les gestionnaires des délégations et prises de fonction proches de l\'échéance';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $today = now()->toDateString();
        $limit = now()->addDays($days)->toDateString();

        $delegations = Delegation::query()
            ->activeOn($today)
            ->whereNotNull('end_at')
            ->whereDate('end_at', '<=', $limit)
            ->count();

        $actings = ActingAssignment::query()
            ->activeOn($today)
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<=', $limit)
            ->count();

        if ($delegations === 0 && $actings === 0) {
            $this->info('Aucune délégation ni prise de fonction à échéance.');

            return self::SUCCESS;
        }

        $managers = User::query()->where('status', 'active')->permission('delegations.manage')->get();
        if ($managers->isEmpty()) {
            $this->warn('Aucun gestionnaire des habilitations à notifier.');

            return self::SUCCESS;
        }

        Notification::send($managers, new DelegationsExpiringNotification($delegations, $actings, $days));
        $this->info("{$managers->count()} gestionnaire(s) notifié(s) — {$delegations} délégation(s), {$actings} prise(s) de fonction.");

        return self::SUCCESS;
    }
}
