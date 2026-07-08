@php
    $moduleIcons = [
        'besoin' => 'document',
        'engagement' => 'briefcase',
        'paiement' => 'wallet',
        'reporting' => 'chart',
        'securite' => 'key',
    ];
@endphp

<div>
    <x-page-header title="Centre de formation" description="Guides par profil pour maîtriser GESBUDEP"
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Formation']]" />

    <x-info-box title="Profil détecté" icon="user" class="mb-6">
        <strong>{{ str_replace('_', ' ', $userRole ?? 'utilisateur') }}</strong> — le module recommandé est présélectionné pour vous.
    </x-info-box>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Liste des modules --}}
        <nav class="space-y-2" aria-label="Modules de formation">
            @foreach ($modules as $key => $module)
                <button type="button" wire:click="$set('activeModule', '{{ $key }}')"
                        @if ($activeModule === $key) aria-current="true" @endif
                        class="focus-ring flex w-full items-start gap-3 rounded-xl border px-4 py-3 text-left transition {{ $activeModule === $key ? 'border-primary-500 bg-primary-50 text-primary-800' : 'border-border bg-surface text-ink hover:bg-canvas' }}">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg {{ $activeModule === $key ? 'bg-primary-100 text-primary-700' : 'bg-canvas text-muted' }}">
                        <x-icon :name="$moduleIcons[$key] ?? 'academic'" class="h-5 w-5" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold">{{ $module['title'] }}</span>
                        <span class="mt-1 flex items-center gap-1 text-xs {{ $activeModule === $key ? 'text-primary-700' : 'text-muted' }}">
                            <x-icon name="clock" class="h-3.5 w-3.5" /> {{ $module['duration'] }}
                        </span>
                    </span>
                </button>
            @endforeach
        </nav>

        {{-- Détail du module --}}
        <div class="space-y-6 lg:col-span-2">
            @if ($activeModule && isset($modules[$activeModule]))
                @php $m = $modules[$activeModule]; @endphp
                <x-card accent>
                    <x-slot:title>{{ $m['title'] }}</x-slot:title>
                    <x-slot:actions>
                        <x-badge variant="primary" dot>{{ $m['duration'] }}</x-badge>
                    </x-slot:actions>

                    <ol class="space-y-4">
                        @foreach ($m['steps'] as $i => $step)
                            <li class="flex items-start gap-3">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary-100 text-xs font-semibold text-primary-700">{{ $i + 1 }}</span>
                                <span class="pt-0.5 text-sm text-ink">{{ $step }}</span>
                            </li>
                        @endforeach
                    </ol>
                </x-card>
            @else
                <x-card>
                    <x-empty-state icon="academic" title="Aucun module sélectionné" description="Choisissez un module dans la liste pour afficher son guide pas à pas." />
                </x-card>
            @endif

            <x-card title="Compte de démonstration" accent>
                <div class="space-y-3 text-sm">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span class="text-muted">Email :</span>
                        <code class="rounded bg-canvas px-2 py-0.5 font-mono text-xs text-ink">narcisse.odoua@ceeac.int</code>
                        <span class="text-muted">Mot de passe :</span>
                        <code class="rounded bg-canvas px-2 py-0.5 font-mono text-xs text-ink">GESBUDEP2026!</code>
                    </div>
                    <p class="flex items-center gap-1.5 text-xs text-muted-soft">
                        <x-icon name="folder" class="h-4 w-4" /> Documentation complète : docs/formation/ dans le dépôt projet.
                    </p>
                </div>
            </x-card>
        </div>
    </div>
</div>
