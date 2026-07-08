<?php

namespace App\Console\Commands;

use App\Models\Need;
use App\Notifications\NeedDecisionNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Rappel d'ÉCHÉANCE DE CORRECTION (Lot 9, §24) : notifie les demandeurs dont un besoin retourné / en
 * attente de complément a dépassé le délai de correction fixé par le valideur. À planifier quotidiennement.
 */
class NotifyCorrectionDueCommand extends Command
{
    protected $signature = 'needs:notify-correction-due';

    protected $description = 'Alerte les demandeurs des corrections de besoins dont le délai est dépassé';

    public function handle(): int
    {
        $needs = Need::query()
            ->whereIn('status', ['returned', 'awaiting_completion'])
            ->whereHas('modifications', fn ($q) => $q->where('type', 'return_scope')
                ->whereNotNull('correction_due_date')
                ->whereDate('correction_due_date', '<=', today()))
            ->with('requester')
            ->get();

        $notified = 0;
        foreach ($needs as $need) {
            if ($need->requester) {
                Notification::send($need->requester, new NeedDecisionNotification($need->reference, 'correction_due', 'Délai de correction dépassé.'));
                $notified++;
            }
        }

        $this->info("{$notified} demandeur(s) notifié(s) d'une correction en retard.");

        return self::SUCCESS;
    }
}
