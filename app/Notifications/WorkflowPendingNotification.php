<?php

namespace App\Notifications;

use App\Models\WorkflowInstance;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class WorkflowPendingNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly WorkflowInstance $instance,
        public readonly string $message,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if (config('mail.default') && config('mail.from.address')) {
            $channels[] = 'mail';
        }
        if (config('webpush.vapid.public_key') && $notifiable instanceof \App\Models\User) {
            if ($notifiable->pushSubscriptions()->exists()) {
                $channels[] = \App\Notifications\Channels\WebPushChannel::class;
            }
        }

        return $channels;
    }

    public function toMail(object $notifiable): \Illuminate\Notifications\Messages\MailMessage
    {
        return (new \Illuminate\Notifications\Messages\MailMessage)
            ->subject('GESBUDEP — Action requise')
            ->line($this->message)
            ->line('Étape : '.($this->instance->currentStep?->label ?? '—'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => $this->message,
            'entity_type' => $this->instance->entity_type,
            'entity_id' => $this->instance->entity_id,
            'workflow_instance_id' => $this->instance->id,
            'step' => $this->instance->currentStep?->label,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Action requise',
            'body' => $this->message,
            'data' => [
                'entity_type' => $this->instance->entity_type,
                'entity_id' => $this->instance->entity_id,
            ],
        ];
    }
}
