{{--
    <x-public.cta> — Bandeau d'appel à l'action.
    Props : title, description, buttonLabel, buttonHref, secondaryLabel, secondaryHref
--}}
@props(['title', 'description' => null, 'buttonLabel' => 'Accéder à mon espace', 'buttonHref' => null, 'secondaryLabel' => null, 'secondaryHref' => null])

<div class="overflow-hidden rounded-3xl bg-linear-to-br from-royal via-royal to-nuit px-6 py-12 text-center shadow-lg sm:px-12">
    <h2 class="mx-auto max-w-2xl text-2xl font-extrabold text-white sm:text-3xl">{{ $title }}</h2>
    @if ($description)
        <p class="mx-auto mt-3 max-w-xl text-base text-white/80">{{ $description }}</p>
    @endif
    <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
        <a href="{{ $buttonHref ?? route('login') }}" class="focus-ring inline-flex items-center gap-2 rounded-lg bg-white px-6 py-3 text-sm font-bold text-royal shadow-sm transition hover:bg-ciel-50">
            <x-icon name="logout" class="h-4 w-4" /> {{ $buttonLabel }}
        </a>
        @if ($secondaryLabel)
            <a href="{{ $secondaryHref ?? '#' }}" class="focus-ring inline-flex items-center gap-2 rounded-lg border border-white/30 px-6 py-3 text-sm font-bold text-white transition hover:bg-white/10">
                {{ $secondaryLabel }}
            </a>
        @endif
    </div>
</div>
