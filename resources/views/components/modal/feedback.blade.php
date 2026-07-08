{{--
    <x-modal.feedback> — Messages de retour d'action en tête de modale.
    Props : feedback (array|null avec type, message, title)
    Affiche aussi les erreurs Livewire globales (@error form, validation générale).
--}}
@props(['feedback' => null])

@php
    $variant = match ($feedback['type'] ?? null) {
        'success' => 'success',
        'warning' => 'warning',
        'danger', 'error' => 'danger',
        default => 'info',
    };
@endphp

<div class="space-y-3">
    @if ($feedback)
        <x-alert :variant="$variant" :title="$feedback['title'] ?? null" class="mb-0!" dismissible wire:key="modal-feedback-{{ md5(json_encode($feedback)) }}">
            {{ $feedback['message'] }}
        </x-alert>
    @endif

    @error('form')
        <x-alert variant="danger" title="Validation" class="mb-0!">{{ $message }}</x-alert>
    @enderror

    @if ($errors->any() && ! $errors->has('form') && ! $feedback)
        <x-alert variant="danger" title="Validation" class="mb-0!">
            Impossible d'enregistrer : veuillez corriger les champs obligatoires.
        </x-alert>
    @endif
</div>
