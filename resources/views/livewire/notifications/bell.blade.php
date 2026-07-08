<div class="relative" x-data="{ open: @entangle('open') }">
    <button type="button" @click="open = !open"
            class="focus-ring relative rounded-lg p-2 text-muted hover:bg-canvas hover:text-ink"
            aria-label="Notifications" :aria-expanded="open">
        <x-icon name="bell" class="h-5 w-5" />
        @if ($unreadCount > 0)
            <span class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-danger-600 px-1 text-[10px] font-bold text-white">{{ min($unreadCount, 9) }}{{ $unreadCount > 9 ? '+' : '' }}</span>
        @endif
    </button>

    <div x-show="open" @click.outside="open = false" x-cloak
         x-transition.opacity.duration.150ms
         class="absolute right-0 top-full z-50 mt-2 w-80 overflow-hidden rounded-xl border border-border bg-surface shadow-lg">
        <div class="flex items-center justify-between border-b border-border px-4 py-3">
            <span class="text-sm font-semibold text-ink">Notifications</span>
            @if ($unreadCount > 0)
                <button type="button" wire:click="markAllRead" class="focus-ring rounded text-xs font-medium text-primary-700 hover:text-primary-800 hover:underline">Tout marquer comme lu</button>
            @endif
        </div>

        <ul class="max-h-80 divide-y divide-border overflow-y-auto">
            @forelse ($items as $item)
                @php
                    $notification = $item['notification'];
                    $url = $item['url'];
                @endphp
                <li wire:key="notif-{{ $notification->id }}">
                    <button type="button"
                        wire:click="openNotification('{{ $notification->id }}')"
                        @class([
                            'focus-ring w-full px-4 py-3 text-left text-sm transition',
                            'cursor-pointer hover:bg-canvas' => (bool) $url,
                            'cursor-default opacity-80' => ! $url,
                            'opacity-60' => $notification->read_at,
                            'bg-primary-50/60' => ! $notification->read_at,
                        ])
                        @if ($url) title="Ouvrir l'enregistrement concerné" @endif>
                        <div class="flex items-start gap-2">
                            @unless ($notification->read_at)
                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-primary-600" aria-hidden="true"></span>
                            @endunless
                            <div class="min-w-0 flex-1">
                                <p class="text-ink">{{ $notification->data['message'] ?? 'Notification' }}</p>
                                @if ($notification->data['step'] ?? null)
                                    <p class="mt-0.5 text-xs text-muted">Étape : {{ $notification->data['step'] }}</p>
                                @endif
                                <p class="mt-1 text-[11px] text-muted-soft">@dateHeureFr($notification->created_at)</p>
                                @if ($url)
                                    <p class="mt-1 text-[11px] font-medium text-primary-700">Voir l'enregistrement →</p>
                                @endif
                            </div>
                        </div>
                    </button>
                </li>
            @empty
                <li class="px-4 py-6">
                    <x-empty-state icon="bell" title="Aucune notification" description="Vous êtes à jour." class="px-0 py-2" />
                </li>
            @endforelse
        </ul>
    </div>
</div>
