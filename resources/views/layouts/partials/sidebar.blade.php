@php
    $menuItems = [
        ['label' => 'Tableau de bord', 'route' => 'dashboard', 'icon' => 'home', 'active' => request()->routeIs('dashboard') && ! request()->routeIs('dashboard.executive')],
        ['label' => 'TB exécutif', 'route' => 'dashboard.executive', 'icon' => 'chart', 'active' => request()->routeIs('dashboard.executive*')],
        [
            'label' => 'Référentiels',
            'icon' => 'database',
            'children' => [
                ['label' => 'Nomenclature budgétaire', 'route' => 'referentiels.nomenclature', 'active' => request()->routeIs('referentiels.nomenclature*')],
                ['label' => 'Sources de financement', 'route' => 'referentiels.funding-sources', 'active' => request()->routeIs('referentiels.funding-sources*')],
                ['label' => 'Partenaires techniques', 'route' => 'referentiels.partners', 'active' => request()->routeIs('referentiels.partners*')],
                ['label' => 'Tiers (fournisseurs & bénéficiaires)', 'route' => 'referentiels.tiers', 'active' => request()->routeIs('referentiels.tiers*')],
                ['label' => 'Structure organisationnelle', 'route' => 'referentiels.organization', 'active' => request()->routeIs('referentiels.organization*')],
            ],
        ],
        [
            'label' => 'Planification & Performance',
            'icon' => 'chart',
            'children' => [
                ['label' => 'Plan Annuel de Performance', 'route' => 'planification.pap', 'active' => request()->routeIs('planification.pap*')],
                ['label' => 'Cadres logiques', 'route' => 'planification.cadres-logiques', 'active' => request()->routeIs('planification.cadres-logiques*')],
                ['label' => 'Indicateurs', 'route' => 'planification.indicateurs', 'active' => request()->routeIs('planification.indicateurs*')],
            ],
        ],
        [
            'label' => 'Budget',
            'icon' => 'wallet',
            'children' => [
                ['label' => 'Exercices budgétaires', 'route' => 'budget.exercises', 'active' => request()->routeIs('budget.exercises*')],
                ['label' => 'Budget par nature et ligne', 'route' => 'budget.lines', 'active' => request()->routeIs('budget.lines*')],
                ['label' => 'Mouvements budgétaires', 'route' => 'budget.movements', 'active' => request()->routeIs('budget.movements*')],
            ],
        ],
        [
            'label' => 'Chaîne de la dépense',
            'icon' => 'flow',
            'children' => [
                ['label' => 'Vue d\'ensemble', 'route' => 'depense.overview', 'active' => request()->routeIs('depense.overview')],
                ['label' => 'Expression de besoins', 'route' => 'depense.besoins', 'active' => request()->routeIs('depense.besoins*')],
                ['label' => 'Engagements', 'route' => 'depense.engagements', 'active' => request()->routeIs('depense.engagements*')],
                ['label' => 'Liquidations', 'route' => 'depense.liquidations', 'active' => request()->routeIs('depense.liquidations*')],
                ['label' => 'Ordonnancements', 'route' => 'depense.ordonnancements', 'active' => request()->routeIs('depense.ordonnancements*')],
                ['label' => 'Bordereaux comptables', 'route' => 'depense.bordereaux', 'active' => request()->routeIs('depense.bordereaux*')],
                ['label' => 'Paiements', 'route' => 'depense.paiements', 'active' => request()->routeIs('depense.paiements') || request()->routeIs('depense.paiements.show')],
                ['label' => 'Lots de paiement', 'route' => 'depense.paiements.lots', 'active' => request()->routeIs('depense.paiements.lots')],
            ],
        ],
        [
            'label' => 'Suivi, Rapprochement & Reporting',
            'icon' => 'chart',
            'children' => [
                ['label' => 'Tableau de bord des risques', 'route' => 'suivi.risques', 'active' => request()->routeIs('suivi.risques*')],
                ['label' => 'Suivi des dossiers', 'route' => 'suivi.dossiers', 'active' => request()->routeIs('suivi.dossiers*')],
                ['label' => 'Suivi budgétaire & performance', 'route' => 'suivi.budget', 'active' => request()->routeIs('suivi.budget*')],
                ['label' => 'Rapprochements', 'route' => 'suivi.rapprochements', 'active' => request()->routeIs('suivi.rapprochements*')],
                ['label' => 'Anomalies & alertes', 'route' => 'suivi.anomalies', 'active' => request()->routeIs('suivi.anomalies*')],
                ['label' => 'Suivi de la performance', 'route' => 'suivi.performance', 'active' => request()->routeIs('suivi.performance*')],
                ['label' => 'Rapports & États', 'route' => 'reporting.index', 'active' => request()->routeIs('reporting*')],
                ['label' => 'Analytique BI', 'route' => 'bi.analytics', 'active' => request()->routeIs('bi*')],
            ],
        ],
        ['label' => 'Formation', 'route' => 'formation', 'icon' => 'academic', 'active' => request()->routeIs('formation*')],
        [
            'label' => 'Administration',
            'icon' => 'settings',
            'children' => [
                ['label' => 'Utilisateurs', 'route' => 'administration.users', 'active' => request()->routeIs('administration.users*')],
                ['label' => 'Affectations org.', 'route' => 'administration.assignments', 'active' => request()->routeIs('administration.assignments*')],
                ['label' => 'Journal d\'audit', 'route' => 'administration.audit', 'active' => request()->routeIs('administration.audit*')],
                ['label' => 'Historique statuts', 'route' => 'administration.status-history', 'active' => request()->routeIs('administration.status-history*')],
                ['label' => 'Documents (GED)', 'route' => 'administration.documents', 'active' => request()->routeIs('administration.documents*')],
                ['label' => 'Rôles & permissions', 'route' => 'administration.roles', 'active' => request()->routeIs('administration.roles*')],
                ['label' => 'Habilitations CEEAC', 'route' => 'administration.habilitations', 'active' => request()->routeIs('administration.habilitations*')],
                ['label' => 'Simulateur d\'accès', 'route' => 'administration.access-simulator', 'active' => request()->routeIs('administration.access-simulator*')],
                ['label' => 'Délégations', 'route' => 'administration.delegations', 'active' => request()->routeIs('administration.delegations*')],
                ['label' => 'Journal connexions', 'route' => 'administration.login-logs', 'active' => request()->routeIs('administration.login-logs*')],
                ['label' => 'Tokens API', 'route' => 'administration.api-tokens', 'active' => request()->routeIs('administration.api-tokens*')],
                ['label' => 'Intégrations', 'route' => 'administration.integrations', 'active' => request()->routeIs('administration.integrations*')],
                ['label' => 'Importation', 'route' => 'administration.imports', 'active' => request()->routeIs('administration.imports*')],
            ],
        ],
    ];
    $menuItems = \App\Support\Navigation::filterMenuItems($menuItems);
@endphp

<aside class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-navy text-white shadow-xl transition-transform duration-200 lg:translate-x-0"
       :class="sidebarOpen && 'translate-x-0'"
       aria-label="Navigation principale">
    {{-- En-tête marque --}}
    <div class="flex h-16 shrink-0 items-center gap-3 border-b border-white/10 px-4">
        <img src="{{ asset('images/logo-ceeac.png') }}" alt="CEEAC" class="h-10 w-10 rounded-full bg-white/95 object-contain p-0.5">
        <div class="leading-tight">
            <p class="text-sm font-bold">GESBUDEP</p>
            <p class="text-[10px] text-white/60">Chaîne de la Dépense &amp; Suivi</p>
        </div>
    </div>

    <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-4">
        @foreach ($menuItems as $item)
            @if (isset($item['children']))
                @php $groupActive = collect($item['children'])->contains(fn ($c) => $c['active'] ?? false); @endphp
                <div x-data="{ open: {{ $groupActive ? 'true' : 'false' }} }">
                    <button type="button" @click="open = !open"
                            class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm text-white/80 transition hover:bg-white/10 focus-ring"
                            :aria-expanded="open.toString()">
                        <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0 text-white/70" />
                        <span class="flex-1 text-left">{{ $item['label'] }}</span>
                        <x-icon name="chevron-down" class="h-4 w-4 shrink-0 transition-transform" ::class="open && 'rotate-180'" />
                    </button>
                    <div x-show="open" x-collapse x-cloak class="ml-4 mt-1 space-y-0.5 border-l border-white/10 pl-3">
                        @foreach ($item['children'] as $child)
                            @php $has = Route::has($child['route']); @endphp
                            <a @if ($has) href="{{ route($child['route']) }}" @else aria-disabled="true" @endif
                               class="block rounded-lg px-3 py-1.5 text-[13px] transition focus-ring
                                   {{ ($child['active'] ?? false) ? 'bg-primary-700 font-medium text-white' : ($has ? 'text-white/70 hover:bg-white/10 hover:text-white' : 'cursor-not-allowed text-white/30') }}">
                                {{ $child['label'] }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @else
                @php $has = Route::has($item['route']); @endphp
                <a @if ($has) href="{{ route($item['route']) }}" @else aria-disabled="true" @endif
                   @if ($item['active'] ?? false) aria-current="page" @endif
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition focus-ring
                       {{ ($item['active'] ?? false) ? 'bg-primary-700 font-medium text-white' : ($has ? 'text-white/80 hover:bg-white/10' : 'cursor-not-allowed text-white/30') }}">
                    <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0" />
                    <span>{{ $item['label'] }}</span>
                </a>
            @endif
        @endforeach
    </nav>

    <div class="shrink-0 border-t border-white/10 p-4">
        @if ($currentExercise ?? null)
            <div class="flex items-center gap-2 rounded-lg bg-white/5 px-3 py-2 text-xs">
                <x-icon name="calendar" class="h-4 w-4 text-white/50" />
                <div>
                    <p class="text-white/50">Exercice</p>
                    <p class="font-semibold">{{ $currentExercise->fiscal_year }}</p>
                </div>
            </div>
        @endif
        <p class="mt-3 text-center text-[10px] text-white/40">© CEEAC — GESBUDEP v1.0.0</p>
    </div>
</aside>
