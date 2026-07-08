{{-- Alias de compatibilité — utiliser désormais <x-badge-statut>. --}}
@props(['status'])

<x-badge-statut :status="$status" {{ $attributes }} />
