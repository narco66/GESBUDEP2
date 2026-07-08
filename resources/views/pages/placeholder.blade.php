<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'GESBUDEP' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-100 font-sans antialiased">
    <div class="flex min-h-screen">
        @include('layouts.partials.sidebar')
        <div class="flex flex-1 flex-col lg:pl-64">
            @include('layouts.partials.header')
            <main class="flex-1 p-4 lg:p-6">
                <div class="mb-6">
                    <nav class="mb-2 text-sm text-slate-500">
                        <span>Accueil</span> <span class="mx-1">›</span> <span class="text-slate-800">{{ $title }}</span>
                    </nav>
                    <h1 class="text-2xl font-bold text-slate-900">{{ $title }}</h1>
                    <p class="mt-1 text-sm text-slate-500">Module en cours de développement.</p>
                </div>
                <div class="rounded-xl border border-blue-200 bg-blue-50 p-6 text-center">
                    <p class="text-sm text-blue-800">Cette fonctionnalité sera implémentée dans le prochain lot de développement.</p>
                </div>
            </main>
        </div>
    </div>
    @livewireScripts
</body>
</html>
