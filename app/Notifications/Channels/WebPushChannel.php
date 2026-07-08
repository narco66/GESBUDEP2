<?php

namespace App\Notifications\Channels;

use App\Services\Notifications\WebPushService;
use Illuminate\Notifications\Notification;

class WebPushChannel
{
    public function __construct(private readonly WebPushService $webPush) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toWebPush')) {
            return;
        }

        $message = $notification->toWebPush($notifiable);
        $this->webPush->sendToUser(
            $notifiable,
            $message['title'] ?? 'GESBUDEP',
            $message['body'] ?? '',
            $message['data'] ?? [],
        );
    }
}
