{{--
    Layout des pages publiques (vitrine + pages annexes) — identité GESBUDEP / CEEAC.
    Police Nunito, header + footer publics. Usage : @extends('layouts.public') + @section('content').
    Variables : $title (titre onglet), $description (meta), $noindex (bool).
--}}
<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a2540">
    @if ($noindex ?? false)<meta name="robots" content="noindex, nofollow">@endif
    <meta name="description" content="{{ $description ?? 'GESBUDEP — Système intégré de Gestion de la Chaîne de la Dépense et de Suivi de la Commission de la CEEAC.' }}">
    <title>{{ isset($title) ? $title.' — GESBUDEP' : 'GESBUDEP — Commission de la CEEAC' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-surface font-nunito text-nuit antialiased" x-data="{ mobileMenu: false }">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-nuit focus:px-4 focus:py-2 focus:text-white">
        Aller au contenu principal
    </a>

    <x-public.header />

    <main id="contenu">
        @yield('content')
    </main>

    <x-public.footer />

    @livewireScripts
</body>
</html>
