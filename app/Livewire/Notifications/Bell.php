<?php

namespace App\Livewire\Notifications;

use App\Services\NotificationLinkResolver;
use Livewire\Component;

class Bell extends Component
{
    public bool $open = false;

    public function openNotification(string $id): void
    {
        $notification = auth()->user()->notifications()->where('id', $id)->first();
        if (! $notification) {
            return;
        }

        if (! $notification->read_at) {
            $notification->markAsRead();
        }

        $this->open = false;

        $url = app(NotificationLinkResolver::class)->resolve($notification->data ?? []);
        if ($url) {
            $this->redirect($url, navigate: true);
        }
    }

    public function markAllRead(): void
    {
        auth()->user()->unreadNotifications->markAsRead();
    }

    public function render()
    {
        $notifications = auth()->user()->notifications()->latest()->limit(10)->get();
        $unreadCount = auth()->user()->unreadNotifications()->count();
        $resolver = app(NotificationLinkResolver::class);

        $items = $notifications->map(fn ($notification) => [
            'notification' => $notification,
            'url' => $resolver->resolve($notification->data ?? []),
        ]);

        return view('livewire.notifications.bell', [
            'items' => $items,
            'unreadCount' => $unreadCount,
        ]);
    }
}
