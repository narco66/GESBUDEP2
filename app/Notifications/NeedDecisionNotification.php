<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifie le DEMANDEUR de la décision prise sur son expression de besoin (Lot 8) :
 * approbation, retour pour correction ou rejet. Multicanal (base + e-mail + push si dispo).
 */
class NeedDecisionNotification extends Notification
{
    use Queueable;

    /** @param 'approved'|'returned'|'rejected'|'complement'|'revision'|'cancelled'|'reopened' $decision */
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
            'approved' => 'approuvé',
            'returned' => 'retourné pour correction',
            'rejected' => 'rejeté',
            'complement' => 'mis en attente de complément',
            'revision' => 'ouvert en révision',
            'cancelled' => 'annulé',
            'reopened' => 'rouvert',
            'correction_due' => 'en retard de correction',
            default => $this->decision,
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('GESBUDEP — Votre besoin '.$this->reference.' a été '.$this->label())
            ->line('Votre expression de besoin '.$this->reference.' a été '.$this->label().'.');

        if ($this->reason) {
            $mail->line('Motif : '.$this->reason);
        }

        return $mail;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'Votre besoin '.$this->reference.' a été '.$this->label().'.',
            'entity_type' => 'Need',
            'reference' => $this->reference,
            'decision' => $this->decision,
            'reason' => $this->reason,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Décision sur '.$this->reference,
            'body' => 'Votre besoin a été '.$this->label().'.',
            'data' => ['entity_type' => 'Need', 'reference' => $this->reference],
        ];
    }
}
