<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte transversale (Lot 9) : synthèse des risques CRITIQUES ouverts (anomalies + écarts non résolus)
 * adressée aux responsables du contrôle, à l'issue du scan automatique. Multicanal (database/mail/webpush).
 */
class MonitoringCriticalNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly int $criticalAnomalies,
        public readonly int $unresolvedDifferences,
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
            ->subject('GESBUDEP — Risques critiques à traiter')
            ->line($this->criticalAnomalies.' anomalie(s) critique(s) et '.$this->unresolvedDifferences.' écart(s) de rapprochement non résolu(s).')
            ->line('Consultez le tableau de bord des risques pour traiter ces éléments.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => $this->criticalAnomalies.' anomalie(s) critique(s), '.$this->unresolvedDifferences.' écart(s) non résolu(s).',
            'entity_type' => 'Monitoring',
            'critical_anomalies' => $this->criticalAnomalies,
            'unresolved_differences' => $this->unresolvedDifferences,
        ];
    }

    /** @return array{title: string, body: string, data: array<string, mixed>} */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => 'GESBUDEP — Risques critiques',
            'body' => $this->criticalAnomalies.' anomalie(s) critique(s), '.$this->unresolvedDifferences.' écart(s) non résolu(s).',
            'data' => ['entity_type' => 'Monitoring'],
        ];
    }
}
