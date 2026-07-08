<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Support\Format;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte l'Agent comptable qu'un ou plusieurs mandats transmis attendent une PRISE EN CHARGE
 * comptable (Lot 9) : les ordonnancements reçus/transmis non encore pris en charge freinent le
 * paiement du créancier. Rappel agrégé (nombre + montant). Multicanal.
 */
class PendingAccountingChargeNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly int $count,
        public readonly float $amount,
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
            ->subject('GESBUDEP — Mandats en attente de prise en charge')
            ->line($this->count.' mandat(s) transmis attendent votre prise en charge comptable.')
            ->line('Montant total concerné : '.Format::money($this->amount).' FCFA.')
            ->line('Procédez à la prise en charge pour permettre la mise en paiement.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => $this->count.' mandat(s) en attente de prise en charge comptable ('.Format::money($this->amount).' FCFA).',
            'entity_type' => 'PaymentOrder',
            'count' => $this->count,
            'amount' => $this->amount,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Mandats à prendre en charge',
            'body' => $this->count.' mandat(s) transmis en attente de prise en charge.',
            'data' => ['entity_type' => 'PaymentOrder', 'count' => $this->count],
        ];
    }
}
