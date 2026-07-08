<?php

namespace App\Console\Commands;

use App\Models\PaymentOrder;
use App\Models\User;
use App\Notifications\PendingAccountingChargeNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Rappel des MANDATS EN ATTENTE DE PRISE EN CHARGE COMPTABLE (Lot 9). Notifie les Agents comptables
 * lorsqu'il existe des ordonnancements transmis/reçus non encore pris en charge — la mise en paiement
 * du créancier est bloquée tant que le comptable n'a pas statué. Rappel agrégé. À planifier quotidien.
 */
class NotifyPendingAccountingChargeCommand extends Command
{
    protected $signature = 'ordonnancements:notify-pending-charge';

    protected $description = 'Alerte les Agents comptables des mandats transmis en attente de prise en charge';

    public function handle(): int
    {
        $pending = PaymentOrder::query()
            ->whereIn('status', ['transmitted', 'received', 'accounting_control'])
            ->get();

        if ($pending->isEmpty()) {
            $this->info('Aucun mandat en attente de prise en charge.');

            return self::SUCCESS;
        }

        $count = $pending->count();
        $amount = (float) $pending->sum('ordered_amount');

        // Les Agents comptables (rôle « comptable ») sont les destinataires de la prise en charge.
        $accountants = User::query()
            ->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('name', 'comptable'))
            ->get();

        if ($accountants->isEmpty()) {
            $this->warn('Aucun Agent comptable actif à notifier.');

            return self::SUCCESS;
        }

        Notification::send($accountants, new PendingAccountingChargeNotification($count, $amount));

        $this->info("{$accountants->count()} Agent(s) comptable(s) notifié(s) — {$count} mandat(s) en attente.");

        return self::SUCCESS;
    }
}
