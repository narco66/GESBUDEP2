{{--
    <x-toast-container> — Notifications éphémères (placé une fois dans le layout).
    Déclenchement côté Livewire :
        $this->dispatch('toast', type: 'success', message: 'Engagement enregistré.');
    Types : success | warning | danger | info
--}}
<div x-data="{
        toasts: [],
        add(detail) {
            const id = Date.now() + Math.random();
            this.toasts.push({ id, type: detail.type || 'info', message: detail.message || '' });
            setTimeout(() => this.remove(id), detail.duration || 5000);
        },
        remove(id) { this.toasts = this.toasts.filter(t => t.id !== id); }
     }"
     @toast.window="add($event.detail)"
     class="pointer-events-none fixed bottom-4 right-4 z-50 flex w-full max-w-sm flex-col gap-2"
     role="region" aria-label="Notifications" aria-live="polite">
    <template x-for="toast in toasts" :key="toast.id">
        <div x-transition.opacity.duration.200ms
             class="pointer-events-auto flex items-start gap-3 rounded-lg border bg-surface px-4 py-3 text-sm shadow-md"
             :class="{
                'border-success-200': toast.type === 'success',
                'border-warning-200': toast.type === 'warning',
                'border-danger-200': toast.type === 'danger',
                'border-info-100': toast.type === 'info',
             }">
            <span class="mt-0.5 h-2.5 w-2.5 shrink-0 rounded-full"
                  :class="{
                    'bg-success-600': toast.type === 'success',
                    'bg-warning-500': toast.type === 'warning',
                    'bg-danger-600': toast.type === 'danger',
                    'bg-info-600': toast.type === 'info',
                  }"></span>
            <p class="flex-1 text-ink-soft" x-text="toast.message"></p>
            <button type="button" @click="remove(toast.id)" class="focus-ring -m-1 rounded p-1 text-muted-soft hover:text-ink" aria-label="Fermer">
                <x-icon name="x" class="h-4 w-4" />
            </button>
        </div>
    </template>
</div>
