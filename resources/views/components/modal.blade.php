{{--
    <x-modal> — Fenêtre modale accessible (focus-trap, Échap, ARIA).
    Props :
      show    : condition d'affichage (ex: $showModal)
      title   : titre
      size    : sm | md | lg | xl
      close   : action Livewire de fermeture (défaut : $set('showModal', false))
      feedback: retour d'action Livewire ($modalFeedback) affiché en tête du modal
    Slots : $slot (contenu), $footer (barre d'actions)
    Usage :
      <x-modal :show="$showModal" title="Nouvel exercice" size="lg">
        …champs…
        <x-slot:footer>
          <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
          <x-button wire:click="save">Enregistrer</x-button>
        </x-slot:footer>
      </x-modal>
--}}
@props(['show' => false, 'title' => '', 'size' => 'md', 'close' => "\$set('showModal', false)", 'feedback' => null])

@php
    $width = ['sm' => 'max-w-md', 'md' => 'max-w-lg', 'lg' => 'max-w-2xl', 'xl' => 'max-w-4xl'][$size] ?? 'max-w-lg';
    $hasFeedback = $feedback || $errors->any();
@endphp

@if ($show)
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4"
         x-data x-trap.noscroll.inert="true"
         @keydown.escape.window="$wire.{{ $close }}"
         role="dialog" aria-modal="true" aria-label="{{ $title }}">
        <div class="fixed inset-0 bg-black/40" wire:click="{{ $close }}" aria-hidden="true"></div>
        <div class="relative w-full {{ $width }} rounded-xl bg-surface shadow-xl">
            <div class="flex items-center justify-between gap-3 border-b border-border px-6 py-4">
                <h3 class="text-lg font-semibold text-ink">{{ $title }}</h3>
                <button type="button" wire:click="{{ $close }}" class="focus-ring rounded-lg p-1 text-muted-soft hover:bg-canvas hover:text-ink" aria-label="Fermer">
                    <x-icon name="x" class="h-5 w-5" />
                </button>
            </div>
            <div class="max-h-[70vh] overflow-y-auto px-6 py-4">
                @if ($hasFeedback)
                    <div class="mb-4">
                        <x-modal.feedback :feedback="$feedback" />
                    </div>
                @endif
                {{ $slot }}
            </div>
            @isset($footer)
                <div class="flex justify-end gap-2 border-t border-border px-6 py-4">{{ $footer }}</div>
            @endisset
        </div>
    </div>
@endif
