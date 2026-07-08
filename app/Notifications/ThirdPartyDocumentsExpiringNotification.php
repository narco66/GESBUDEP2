<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte les gestionnaires du référentiel des pièces documentaires de tiers EXPIRÉES ou proches de
 * l'expiration (Lot 9), afin d'en obtenir le renouvellement. Rappel agrégé. Multicanal.
 */
class ThirdPartyDocumentsExpiringNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly int $expiring,
        public readonly int $expired,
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
            ->subject('GESBUDEP — Pièces de tiers à renouveler')
            ->line($this->expired.' pièce(s) expirée(s) et '.$this->expiring.' pièce(s) bientôt expirée(s) au référentiel des tiers.')
            ->line('Procédez au renouvellement pour maintenir la conformité documentaire.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => $this->expired.' pièce(s) expirée(s), '.$this->expiring.' bientôt expirée(s) — tiers.',
            'entity_type' => 'ThirdPartyDocument',
            'expiring' => $this->expiring,
            'expired' => $this->expired,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Pièces de tiers à renouveler',
            'body' => $this->expired.' expirée(s), '.$this->expiring.' bientôt expirée(s).',
            'data' => ['entity_type' => 'ThirdPartyDocument'],
        ];
    }
}
