{{--
    Layout minimal pour les pages d'erreur — robuste (aucune dépendance Livewire,
    ni session, ni base de données), pour rester affichable même en cas de panne.
    Usage : @extends('layouts.error') + @section('code'/'title'/'message'/'action').
--}}
<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0a2540">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Erreur') — GESBUDEP</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-nuit font-nunito text-white antialiased">
    <div class="flex min-h-screen items-center justify-center bg-linear-to-br from-nuit via-royal-700 to-royal p-4">
        <div class="w-full max-w-lg text-center">
            <img src="/images/logo-ceeac.png" alt="Commission de la CEEAC" class="mx-auto h-16 w-16 rounded-full bg-white/95 object-contain p-1">

            <p class="mt-8 text-6xl font-black tracking-tight text-ciel sm:text-7xl">@yield('code')</p>
            <h1 class="mt-3 text-2xl font-extrabold text-white sm:text-3xl">@yield('heading')</h1>
            <p class="mx-auto mt-3 max-w-md text-base text-white/70">@yield('message')</p>

            <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
                @hasSection('action')
                    @yield('action')
                @else
                    <a href="/" class="inline-flex items-center gap-2 rounded-lg bg-white px-6 py-3 text-sm font-bold text-royal shadow-sm transition hover:bg-ciel-50">
                        Retour à l'accueil
                    </a>
                @endif
            </div>

            <p class="mt-10 text-xs text-white/40">GESBUDEP — Commission de la CEEAC · Support : Direction des Systèmes d'Information</p>
        </div>
    </div>
</body>
</html>
