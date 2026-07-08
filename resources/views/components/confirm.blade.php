{{--
    <x-confirm> — Boîte de confirmation d'action irréversible (Alpine, réutilisable).
    Déclenchement : bouton portant `x-confirm="{ action, message, title, variant }"`
    (dispatch d'un événement `confirm:open`). Placer <x-confirm /> une fois par page.
    Alternative simple : utiliser wire:confirm de Livewire pour les cas basiques.
    Usage :
      <button @click="$dispatch('confirm:open', {
                title: 'Annuler l\'engagement',
                message: 'Cette action est irréversible. Continuer ?',
                variant: 'danger',
                onConfirm: () => $wire.cancel() })">Annuler</button>
      <x-confirm />
--}}
<div x-data="{
        open: false, title: '', message: '', confirmLabel: 'Confirmer', variant: 'danger', onConfirm: null,
        show(d) {
            this.title = d.title || 'Confirmer l\'action';
            this.message = d.message || 'Voulez-vous vraiment continuer ?';
            this.confirmLabel = d.confirmLabel || 'Confirmer';
            this.variant = d.variant || 'danger';
            this.onConfirm = d.onConfirm || null;
            this.open = true;
        },
        accept() { if (this.onConfirm) this.onConfirm(); this.open = false; }
     }"
     @confirm:open.window="show($event.detail)"
     x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4"
     x-trap.noscroll="open" @keydown.escape.window="open = false"
     role="alertdialog" aria-modal="true" :aria-label="title">
    <div class="fixed inset-0 bg-black/40" @click="open = false" aria-hidden="true"></div>
    <div class="relative w-full max-w-md rounded-xl bg-surface p-6 shadow-xl">
        <div class="flex items-start gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full"
                 :class="variant === 'danger' ? 'bg-danger-100 text-danger-600' : 'bg-warning-100 text-warning-600'">
                <x-icon name="exclamation" class="h-5 w-5" />
            </div>
            <div class="flex-1">
                <h3 class="text-base font-semibold text-ink" x-text="title"></h3>
                <p class="mt-1 text-sm text-muted" x-text="message"></p>
            </div>
        </div>
        <div class="mt-6 flex justify-end gap-2">
            <x-button variant="secondary" x-on:click="open = false">Annuler</x-button>
            <button type="button" @click="accept()"
                    class="focus-ring inline-flex h-10 items-center justify-center rounded-lg px-4 text-sm font-medium text-white shadow-sm transition"
                    :class="variant === 'danger' ? 'bg-danger-600 hover:bg-danger-700' : 'bg-warning-600 hover:bg-warning-700'"
                    x-text="confirmLabel"></button>
        </div>
    </div>
</div>
