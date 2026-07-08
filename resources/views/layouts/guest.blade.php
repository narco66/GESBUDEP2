<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a2540">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? 'Connexion' }} — GESBUDEP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-nuit font-nunito text-nuit antialiased">
    <div class="flex min-h-screen items-center justify-center bg-linear-to-br from-nuit via-royal-700 to-royal p-4">
        <div class="w-full max-w-md">
            <div class="mb-6 flex flex-col items-center gap-3 text-center">
                <a href="{{ route('home') }}" class="focus-ring rounded-full">
                    <img src="{{ asset('images/logo-ceeac.png') }}" alt="Commission de la CEEAC" class="h-16 w-16 rounded-full bg-white/95 object-contain p-1">
                </a>
                <div>
                    <p class="text-xl font-extrabold text-white">GESBUDEP</p>
                    <p class="text-xs text-ciel">Gestion de la Chaîne de la Dépense et de Suivi — CEEAC</p>
                </div>
            </div>

            <div class="rounded-2xl bg-surface p-6 shadow-xl sm:p-8">
                {{ $slot ?? '' }}
                @yield('content')
            </div>

            <p class="mt-6 text-center text-xs text-white/50">
                <a href="{{ route('home') }}" class="focus-ring rounded hover:text-white">&larr; Retour à l'accueil</a>
                <span class="mx-2">·</span> © 2026 Commission de la CEEAC
            </p>
        </div>
    </div>
    @livewireScripts
</body>
</html>
