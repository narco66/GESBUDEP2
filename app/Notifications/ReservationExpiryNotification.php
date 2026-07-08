<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte le GESTIONNAIRE qu'une RÉSERVATION DE CRÉDIT d'un engagement non encore visé arrive à
 * échéance (Lot 9). Une réservation expirée bloque le visa (règle Lot 4) : le rappel invite à
 * finaliser ou régénérer la réservation avant sa date limite. Multicanal.
 */
class ReservationExpiryNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $reference,
        public readonly string $expiresOn,
        public readonly int $daysLeft,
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

    private function urgency(): string
    {
        return $this->daysLeft <= 0
            ? 'a expiré : régénérez la réservation avant de viser'
            : 'expire dans '.$this->daysLeft.' jour(s)';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('GESBUDEP — Réservation de crédit de l\'engagement '.$this->reference.' à échéance')
            ->line('La réservation de crédit de l\'engagement '.$this->reference.' '.$this->urgency().'.')
            ->line('Date d\'expiration : '.$this->expiresOn.'.')
            ->line('Finalisez le visa ou régénérez la réservation pour éviter le dégel des crédits.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'Réservation de l\'engagement '.$this->reference.' '.$this->urgency().'.',
            'entity_type' => 'Commitment',
            'reference' => $this->reference,
            'expires_on' => $this->expiresOn,
            'days_left' => $this->daysLeft,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Réservation à échéance',
            'body' => 'Engagement '.$this->reference.' : réservation '.$this->urgency().'.',
            'data' => ['entity_type' => 'Commitment', 'reference' => $this->reference],
        ];
    }
}
