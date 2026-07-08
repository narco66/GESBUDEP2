<?php

namespace App\Console\Commands;

use App\Models\CreditReservation;
use App\Models\User;
use App\Notifications\ReservationExpiryNotification;
use App\Support\Format;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Rappel d'échéance des réservations de crédit (Lot 9). Notifie le gestionnaire des engagements
 * NON encore visés dont la réservation active arrive à expiration dans le délai imparti (ou est déjà
 * expirée). Un rappel par engagement (échéance la plus proche). Idempotent à l'exécution : à
 * planifier quotidiennement (schedule).
 */
class NotifyExpiringReservationsCommand extends Command
{
    protected $signature = 'engagements:notify-expiring-reservations {--days=7 : Fenêtre d\'alerte avant expiration (jours)}';

    protected $description = 'Alerte les gestionnaires des réservations de crédit arrivant à échéance sur les engagements non visés';

    /** Statuts d'engagements encore en préparation (réservation consommable au visa). */
    private const IN_PROGRESS = ['draft', 'reserved', 'in_control', 'submitted', 'budget_control', 'returned'];

    public function handle(): int
    {
        $days = max(0, (int) $this->option('days'));
        $threshold = now()->addDays($days)->endOfDay();

        $reservations = CreditReservation::query()
            ->where('status', 'active')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $threshold)
            ->with('commitmentLine.commitment.manager', 'commitmentLine.commitment.need')
            ->get();

        // Un seul rappel par engagement : on retient l'échéance la plus proche.
        $perCommitment = [];
        foreach ($reservations as $reservation) {
            $commitment = $reservation->commitmentLine?->commitment;
            if (! $commitment || ! in_array($commitment->status, self::IN_PROGRESS, true)) {
                continue;
            }
            $current = $perCommitment[$commitment->id] ?? null;
            if ($current === null || $reservation->expires_at->lt($current['reservation']->expires_at)) {
                $perCommitment[$commitment->id] = ['commitment' => $commitment, 'reservation' => $reservation];
            }
        }

        $sent = 0;
        foreach ($perCommitment as $entry) {
            $commitment = $entry['commitment'];
            $expiresAt = $entry['reservation']->expires_at;

            $manager = $commitment->manager
                ?? ($commitment->manager_id ? User::query()->find($commitment->manager_id) : null)
                ?? User::query()->find($commitment->created_by);
            if (! $manager) {
                continue;
            }

            $daysLeft = (int) now()->startOfDay()->diffInDays($expiresAt->copy()->startOfDay(), false);
            Notification::send($manager, new ReservationExpiryNotification(
                $commitment->reference,
                Format::dateFr($expiresAt),
                $daysLeft,
            ));
            $sent++;
        }

        $this->info("{$sent} rappel(s) d'échéance de réservation envoyé(s).");

        return self::SUCCESS;
    }
}
