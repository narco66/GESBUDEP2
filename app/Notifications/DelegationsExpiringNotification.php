<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte les gestionnaires des habilitations des DÉLÉGATIONS et PRISES DE FONCTION (intérims/suppléances)
 * proches de leur échéance (Lot 9), afin d'en organiser le renouvellement ou la clôture avant expiration.
 * Rappel agrégé. Multicanal.
 */
class DelegationsExpiringNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly int $delegations,
        public readonly int $actingAssignments,
        public readonly int $days,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if (config('mail.default') && config('mail.from.address')) {
            $channels[] = 'mail';
        }
        if (config('webpush.vapid.public_key') && $notifiable instanceof User && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('GESBUDEP — Délégations à échéance')
            ->line($this->delegations.' délégation(s) et '.$this->actingAssignments.' prise(s) de fonction arrivent à échéance sous '.$this->days.' jours.')
            ->line('Renouvelez ou clôturez ces actes pour maintenir la continuité des habilitations.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => $this->delegations.' délégation(s) et '.$this->actingAssignments.' intérim(s)/suppléance(s) à échéance sous '.$this->days.' j.',
            'entity_type' => 'Delegation',
            'delegations' => $this->delegations,
            'acting_assignments' => $this->actingAssignments,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Délégations à échéance',
            'body' => $this->delegations.' délégation(s), '.$this->actingAssignments.' prise(s) de fonction sous '.$this->days.' j.',
            'data' => ['entity_type' => 'Delegation'],
        ];
    }
}
