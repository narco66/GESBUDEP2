<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#001529">
    <link rel="manifest" href="/manifest.json">
    <title>{{ $title ?? 'GESBUDEP' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-canvas font-sans text-ink-soft antialiased" x-data="{ sidebarOpen: false }">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-navy focus:px-4 focus:py-2 focus:text-white">
        Aller au contenu principal
    </a>

    {{-- Overlay mobile --}}
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"
         class="fixed inset-0 z-30 bg-black/50 lg:hidden" aria-hidden="true"></div>

    <div class="flex min-h-screen">
        @include('layouts.partials.sidebar')

        <div class="flex flex-1 flex-col lg:pl-64">
            @include('layouts.partials.header')

            <main id="contenu" class="flex-1 p-4 lg:p-6">
                @if (session('success'))
                    <x-alert variant="success" class="mb-4">{{ session('success') }}</x-alert>
                @endif
                @if (session('error'))
                    <x-alert variant="danger" class="mb-4">{{ session('error') }}</x-alert>
                @endif

                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Conteneur de notifications éphémères --}}
    <x-toast-container />

    @livewireScripts
</body>
</html>
