<header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-border bg-surface px-4 shadow-sm lg:px-6">
    <div class="flex flex-1 items-center gap-3">
        <button type="button" @click="sidebarOpen = !sidebarOpen"
                class="focus-ring rounded-lg p-2 text-muted hover:bg-canvas lg:hidden" aria-label="Ouvrir le menu">
            <x-icon name="menu" class="h-6 w-6" />
        </button>
        <livewire:global-search />
    </div>

    <div class="flex items-center gap-3">
        @if ($currentExercise ?? null)
            <div class="hidden items-center gap-2 rounded-lg border border-border px-3 py-1.5 text-sm md:flex">
                <x-icon name="calendar" class="h-4 w-4 text-muted" />
                <span class="font-medium text-ink">Exercice {{ $currentExercise->fiscal_year }}</span>
            </div>
        @endif

        <a href="{{ route('reporting.index') }}" class="focus-ring hidden rounded-lg p-2 text-muted hover:bg-canvas hover:text-ink sm:block" title="Aide" aria-label="Aide">
            <x-icon name="help" class="h-5 w-5" />
        </a>

        <livewire:notifications.bell />

        <div class="flex items-center gap-3 border-l border-border pl-3">
            <a href="{{ route('profile') }}" class="focus-ring flex items-center gap-3 rounded-lg p-1 hover:bg-canvas">
                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-navy text-sm font-semibold text-white">
                    {{ strtoupper(mb_substr(auth()->user()->display_name ?? 'U', 0, 1)) }}
                </span>
                <span class="hidden text-sm leading-tight md:block">
                    <span class="block font-medium text-ink">{{ auth()->user()->display_name ?? '' }}</span>
                    <span class="block text-xs text-muted">{{ auth()->user()->roles->first()?->name ?? 'Utilisateur' }}</span>
                </span>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="focus-ring rounded-lg p-2 text-muted-soft hover:bg-canvas hover:text-ink" title="Déconnexion" aria-label="Déconnexion">
                    <x-icon name="logout" class="h-5 w-5" />
                </button>
            </form>
        </div>
    </div>
</header>
