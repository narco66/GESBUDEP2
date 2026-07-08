<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte le gestionnaire qu'un SERVICE FAIT CERTIFIÉ n'a pas encore donné lieu à une liquidation
 * (Lot 9) : la dette peut être liquidée, il convient de constituer le dossier. Multicanal.
 */
class ServiceToLiquidateNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $commitmentReference,
        public readonly string $certificationReference,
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
            ->subject('GESBUDEP — Service fait à liquider (engagement '.$this->commitmentReference.')')
            ->line('Le service fait certifié '.$this->certificationReference.' de l\'engagement '.$this->commitmentReference.' n\'a pas encore été liquidé.')
            ->line('Constituez le dossier de liquidation pour permettre le paiement du créancier.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'Service fait certifié à liquider — engagement '.$this->commitmentReference.'.',
            'entity_type' => 'Commitment',
            'reference' => $this->commitmentReference,
            'certification' => $this->certificationReference,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Service fait à liquider',
            'body' => 'Engagement '.$this->commitmentReference.' : service fait certifié non liquidé.',
            'data' => ['entity_type' => 'Commitment', 'reference' => $this->commitmentReference],
        ];
    }
}
