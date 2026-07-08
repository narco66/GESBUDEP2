<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentsToReconcileNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Rappel des PAIEMENTS EXÉCUTÉS NON RAPPROCHÉS (Lot 9). Le rapprochement bancaire étant obligatoire,
 * notifie les comptables lorsqu'il subsiste des paiements exécutés/comptabilisés non rapprochés. Rappel
 * agrégé. À planifier quotidiennement.
 */
class NotifyPaymentsToReconcileCommand extends Command
{
    protected $signature = 'payments:notify-to-reconcile';

    protected $description = 'Alerte les comptables des paiements exécutés en attente de rapprochement bancaire';

    public function handle(): int
    {
        $pending = Payment::query()->whereIn('status', ['executed', 'accounted', 'in_reconciliation'])->get();

        if ($pending->isEmpty()) {
            $this->info('Aucun paiement en attente de rapprochement.');

            return self::SUCCESS;
        }

        $count = $pending->count();
        $amount = (float) $pending->sum('amount');

        $accountants = User::query()
            ->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('name', 'comptable'))
            ->get();

        if ($accountants->isEmpty()) {
            $this->warn('Aucun comptable actif à notifier.');

            return self::SUCCESS;
        }

        Notification::send($accountants, new PaymentsToReconcileNotification($count, $amount));
        $this->info("{$accountants->count()} comptable(s) notifié(s) — {$count} paiement(s) à rapprocher.");

        return self::SUCCESS;
    }
}
