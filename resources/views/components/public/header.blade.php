{{-- <x-public.header> — En-tête des pages publiques (logo, navigation, connexion, menu mobile). --}}
@php
    $home = Route::has('home') ? route('home') : '/';
    $nav = [
        ['label' => 'Accueil', 'href' => $home],
        ['label' => 'Fonctionnalités', 'href' => $home.'#fonctionnalites'],
        ['label' => 'La chaîne de la dépense', 'href' => $home.'#chaine'],
        ['label' => 'À propos', 'href' => Route::has('about') ? route('about') : $home],
        ['label' => 'Aide', 'href' => Route::has('help') ? route('help') : $home],
    ];
@endphp

<header class="sticky top-0 z-40 border-b border-ciel-100 bg-surface/95 backdrop-blur">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
        {{-- Marque --}}
        <a href="{{ $home }}" class="focus-ring flex items-center gap-3 rounded-lg">
            <img src="{{ asset('images/logo-ceeac.png') }}" alt="Commission de la CEEAC" class="h-11 w-11 shrink-0 object-contain">
            <span class="leading-tight">
                <span class="block text-lg font-extrabold text-nuit">GESBUDEP</span>
                <span class="hidden text-[11px] font-semibold text-royal sm:block">Chaîne de la Dépense &amp; Suivi — CEEAC</span>
            </span>
        </a>

        {{-- Navigation desktop --}}
        <nav class="hidden items-center gap-1 lg:flex" aria-label="Navigation principale">
            @foreach ($nav as $item)
                <a href="{{ $item['href'] }}" class="focus-ring rounded-lg px-3 py-2 text-sm font-semibold text-nuit-700 transition hover:bg-ciel-50 hover:text-royal">{{ $item['label'] }}</a>
            @endforeach
        </nav>

        <div class="flex items-center gap-2">
            <a href="{{ route('login') }}" class="focus-ring hidden items-center gap-2 rounded-lg bg-royal px-4 py-2 text-sm font-bold text-white shadow-sm transition hover:bg-royal-700 sm:inline-flex">
                <x-icon name="logout" class="h-4 w-4" /> Se connecter
            </a>
            {{-- Burger mobile --}}
            <button type="button" @click="mobileMenu = !mobileMenu" class="focus-ring rounded-lg p-2 text-nuit lg:hidden" :aria-expanded="mobileMenu.toString()" aria-label="Ouvrir le menu">
                <x-icon name="menu" x-show="!mobileMenu" class="h-6 w-6" />
                <x-icon name="x" x-show="mobileMenu" x-cloak class="h-6 w-6" />
            </button>
        </div>
    </div>

    {{-- Panneau mobile --}}
    <div x-show="mobileMenu" x-collapse x-cloak class="border-t border-ciel-100 bg-surface lg:hidden">
        <nav class="mx-auto max-w-7xl space-y-1 px-4 py-3" aria-label="Navigation mobile">
            @foreach ($nav as $item)
                <a href="{{ $item['href'] }}" class="focus-ring block rounded-lg px-3 py-2.5 text-sm font-semibold text-nuit-700 hover:bg-ciel-50 hover:text-royal">{{ $item['label'] }}</a>
            @endforeach
            <a href="{{ route('login') }}" class="focus-ring mt-2 flex items-center justify-center gap-2 rounded-lg bg-royal px-4 py-2.5 text-sm font-bold text-white hover:bg-royal-700">
                <x-icon name="logout" class="h-4 w-4" /> Se connecter
            </a>
        </nav>
    </div>
</header>
