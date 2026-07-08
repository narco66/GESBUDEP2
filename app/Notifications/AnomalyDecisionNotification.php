<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifie un acteur d'une décision sur une anomalie (Lot 6) : affectation, correction, clôture.
 * Multicanal (database/mail/webpush).
 */
class AnomalyDecisionNotification extends Notification
{
    use Queueable;

    /** @param 'assigned'|'corrected'|'closed'|'critical' $decision */
    public function __construct(
        public readonly string $reference,
        public readonly string $decision,
        public readonly string $title,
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

    private function label(): string
    {
        return match ($this->decision) {
            'assigned' => 'vous a été affectée',
            'corrected' => 'a été corrigée',
            'closed' => 'a été clôturée',
            'critical' => 'critique a été détectée',
            default => $this->decision,
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('GESBUDEP — Anomalie '.$this->reference)
            ->line('L\'anomalie '.$this->reference.' ('.$this->title.') '.$this->label().'.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'Anomalie '.$this->reference.' : '.$this->title.' — '.$this->label().'.',
            'entity_type' => 'Anomaly',
            'reference' => $this->reference,
            'decision' => $this->decision,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Anomalie '.$this->reference,
            'body' => $this->title.' — '.$this->label().'.',
            'data' => ['entity_type' => 'Anomaly', 'reference' => $this->reference],
        ];
    }
}
