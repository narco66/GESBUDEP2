<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifie le GESTIONNAIRE de la décision prise sur son paiement (Lot 2) : validation, retour pour
 * correction, rejet ou suspension. Multicanal (database/mail/webpush).
 */
class PaymentDecisionNotification extends Notification
{
    use Queueable;

    /** @param 'validated'|'returned'|'rejected'|'suspended'|'submitted' $decision */
    public function __construct(
        public readonly string $reference,
        public readonly string $decision,
        public readonly ?string $reason = null,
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
            'validated' => 'validé',
            'returned' => 'retourné pour correction',
            'rejected' => 'rejeté',
            'suspended' => 'suspendu',
            'submitted' => 'soumis au contrôle',
            default => $this->decision,
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('GESBUDEP — Paiement '.$this->reference.' : '.$this->label())
            ->line('Le paiement '.$this->reference.' a été '.$this->label().'.');

        if ($this->reason) {
            $mail->line('Motif : '.$this->reason);
        }

        return $mail;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'Paiement '.$this->reference.' : '.$this->label().'.',
            'entity_type' => 'Payment',
            'reference' => $this->reference,
            'decision' => $this->decision,
            'reason' => $this->reason,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Paiement '.$this->reference,
            'body' => 'Paiement '.$this->label().'.',
            'data' => ['entity_type' => 'Payment', 'reference' => $this->reference],
        ];
    }
}
