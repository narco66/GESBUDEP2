<?php

namespace App\Services\Notifications;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushService
{
    public function isConfigured(): bool
    {
        return filled(config('webpush.vapid.public_key'))
            && filled(config('webpush.vapid.private_key'));
    }

    public function publicKey(): ?string
    {
        return config('webpush.vapid.public_key');
    }

    public function subscribe(User $user, array $subscription): PushSubscription
    {
        return PushSubscription::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'endpoint' => $subscription['endpoint'],
            ],
            [
                'public_key' => $subscription['keys']['p256dh'] ?? $subscription['public_key'] ?? '',
                'auth_token' => $subscription['keys']['auth'] ?? $subscription['auth_token'] ?? '',
                'content_encoding' => $subscription['contentEncoding'] ?? 'aesgcm',
            ]
        );
    }

    public function unsubscribe(User $user, string $endpoint): void
    {
        PushSubscription::query()
            ->where('user_id', $user->id)
            ->where('endpoint', $endpoint)
            ->delete();
    }

    public function sendToUser(User $user, string $title, string $body, array $data = []): int
    {
        if (! $this->isConfigured()) {
            return 0;
        }

        $subscriptions = PushSubscription::query()->where('user_id', $user->id)->get();
        $sent = 0;

        foreach ($subscriptions as $sub) {
            if ($this->send($sub, $title, $body, $data)) {
                $sent++;
            }
        }

        return $sent;
    }

    public function send(PushSubscription $sub, string $title, string $body, array $data = []): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('webpush.vapid.subject'),
                    'publicKey' => config('webpush.vapid.public_key'),
                    'privateKey' => config('webpush.vapid.private_key'),
                ],
            ]);

            $subscription = Subscription::create([
                'endpoint' => $sub->endpoint,
                'publicKey' => $sub->public_key,
                'authToken' => $sub->auth_token,
                'contentEncoding' => $sub->content_encoding,
            ]);

            $payload = json_encode(array_merge([
                'title' => $title,
                'body' => $body,
            ], $data));

            $webPush->queueNotification($subscription, $payload);
            foreach ($webPush->flush() as $report) {
                if (! $report->isSuccess()) {
                    if ($report->isSubscriptionExpired()) {
                        PushSubscription::query()->where('endpoint', $sub->endpoint)->delete();
                    }

                    return false;
                }
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('WebPush send failed', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
