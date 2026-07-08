<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifie l'auteur d'un tiers de la décision de qualification prise (Lot 2) : qualifié, validé, rejeté,
 * suspendu, bloqué ou complément demandé. Multicanal (database/mail/webpush).
 */
class ThirdPartyDecisionNotification extends Notification
{
    use Queueable;

    /** @param 'qualified'|'validated'|'rejected'|'suspended'|'blocked'|'completion'|'restored' $decision */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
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
            'qualified' => 'qualifié',
            'validated' => 'validé',
            'rejected' => 'rejeté',
            'suspended' => 'suspendu',
            'blocked' => 'bloqué',
            'completion' => 'en attente de complément',
            'restored' => 'réactivé',
            default => $this->decision,
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('GESBUDEP — Tiers '.$this->code.' : '.$this->label())
            ->line('Le tiers '.$this->name.' ('.$this->code.') a été '.$this->label().'.');

        if ($this->reason) {
            $mail->line('Motif : '.$this->reason);
        }

        return $mail;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'Tiers '.$this->code.' : '.$this->label().'.',
            'entity_type' => 'ThirdParty',
            'code' => $this->code,
            'decision' => $this->decision,
            'reason' => $this->reason,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Tiers '.$this->code,
            'body' => 'Tiers '.$this->label().'.',
            'data' => ['entity_type' => 'ThirdParty', 'code' => $this->code],
        ];
    }
}
