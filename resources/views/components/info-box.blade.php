{{--
    <x-info-box> — Encart informatif discret (fond bleu clair).
    Props : title (optionnel), icon (défaut « info »)
    Usage : <x-info-box title="À savoir">La réservation sera effectuée à l'étape suivante.</x-info-box>
--}}
@props(['title' => null, 'icon' => 'info'])

<div {{ $attributes->merge(['class' => 'flex items-start gap-3 rounded-lg border border-info-100 bg-info-50 px-4 py-3 text-sm text-info-700']) }}>
    <x-icon :name="$icon" class="mt-0.5 h-5 w-5 shrink-0 text-info-600" />
    <div class="flex-1">
        @if ($title)<p class="font-semibold">{{ $title }}</p>@endif
        <div @class(['mt-0.5 text-info-700/90' => $title])>{{ $slot }}</div>
    </div>
</div>
