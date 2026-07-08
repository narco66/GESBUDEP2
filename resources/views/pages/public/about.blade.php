@extends('layouts.public')
@section('title', 'À propos')
@section('content')

    {{-- ============================ HERO ============================ --}}
    <section class="border-b border-ciel-100 bg-ciel-50">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
            <x-public.section-title :level="1" eyebrow="À propos de GESBUDEP"
                title="Un système intégré au service de la dépense publique"
                description="GESBUDEP est le système d'information de gestion de la chaîne de la dépense et de suivi de la performance de la Commission de la Communauté Économique des États de l'Afrique Centrale. Il couvre l'ensemble du cycle budgétaire, de l'expression des besoins jusqu'au paiement et à la reddition des comptes." />
        </div>
    </section>

    {{-- ============================ CONTEXTE INSTITUTIONNEL ============================ --}}
    <section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
        <div class="grid gap-12 lg:grid-cols-2 lg:items-start">
            <div class="max-w-3xl">
                <x-public.section-title eyebrow="Contexte institutionnel"
                    title="La Commission de la CEEAC" />
                <div class="mt-6 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        La Communauté Économique des États de l'Afrique Centrale (CEEAC) est une organisation
                        d'intégration régionale qui réunit onze États membres d'Afrique centrale. Elle a pour vocation
                        de promouvoir la coopération et le développement économique, social et culturel de la sous-région,
                        ainsi que la paix et la stabilité.
                    </p>
                    <p>
                        La Commission de la CEEAC, dont le siège est établi à Libreville, en République gabonaise,
                        constitue l'organe exécutif de la Communauté. À ce titre, elle met en œuvre les décisions des
                        instances communautaires et assure la gestion administrative, budgétaire et financière de
                        l'organisation, dans le respect des règles de la comptabilité publique et des principes de
                        transparence.
                    </p>
                    <p>
                        C'est dans ce cadre que la Commission s'est dotée de GESBUDEP, afin de moderniser et de sécuriser
                        l'exécution de son budget et d'en renforcer le pilotage.
                    </p>
                </div>
            </div>

            <div class="rounded-2xl border border-ciel-100 bg-surface p-6 shadow-sm sm:p-8">
                <p class="text-sm font-bold uppercase tracking-wide text-royal">En bref</p>
                <dl class="mt-6 divide-y divide-ciel-100">
                    @foreach ([
                        ['bank', 'Organisation', 'Communauté Économique des États de l\'Afrique Centrale'],
                        ['users', 'États membres', 'Onze États d\'Afrique centrale'],
                        ['briefcase', 'Organe exécutif', 'Commission de la CEEAC'],
                        ['home', 'Siège', 'Libreville, République gabonaise'],
                        ['flow', 'Périmètre du système', 'Chaîne de la dépense et suivi de la performance'],
                    ] as [$ic, $t, $d])
                        <div class="flex items-start gap-4 py-4 first:pt-0 last:pb-0">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-ciel-50 text-royal">
                                <x-icon :name="$ic" class="h-5 w-5" />
                            </span>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-600">{{ $t }}</dt>
                                <dd class="mt-0.5 text-sm font-semibold text-nuit">{{ $d }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </div>
        </div>
    </section>

    {{-- ============================ OBJECTIFS DU SYSTÈME ============================ --}}
    <section class="bg-ciel-50 py-16">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <x-public.section-title eyebrow="Objectifs du système"
                title="Ce que GESBUDEP vise à garantir"
                description="Le système répond à un double impératif : maîtriser l'exécution de la dépense et démontrer la performance de l'action publique communautaire."
                center />
            <div class="mt-12 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                <x-public.feature-card icon="database" color="royal" title="Unifier les référentiels">
                    Nomenclatures budgétaires, sources de financement et structure organisationnelle partagées et
                    versionnées par exercice, pour une donnée unique et cohérente.
                </x-public.feature-card>
                <x-public.feature-card icon="key" color="bleu" title="Sécuriser la chaîne de la dépense">
                    Un circuit normé, des contrôles à chaque étape et une séparation stricte des fonctions, de
                    l'engagement au paiement.
                </x-public.feature-card>
                <x-public.feature-card icon="chart" color="ciel" title="Relier exécution et performance">
                    Un rattachement de la dépense aux cadres de résultats (gestion axée sur les résultats, RBM/GAR)
                    pour mesurer l'atteinte des objectifs.
                </x-public.feature-card>
                <x-public.feature-card icon="eye" color="or" title="Garantir la traçabilité">
                    Une piste d'audit inaltérable retraçant chaque acte, son auteur et son horodatage, sur l'ensemble
                    du cycle de vie des dossiers.
                </x-public.feature-card>
            </div>
        </div>
    </section>

    {{-- ============================ GOUVERNANCE DU PROJET ============================ --}}
    <section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
        <x-public.section-title eyebrow="Gouvernance du projet"
            title="Une maîtrise d'ouvrage institutionnelle" />
        <div class="mt-10 grid gap-6 md:grid-cols-2">
            <div class="rounded-2xl border border-ciel-100 bg-surface p-6 shadow-sm sm:p-8">
                <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-ciel-50 text-royal">
                    <x-icon name="bank" class="h-6 w-6" />
                </span>
                <h3 class="mt-4 text-lg font-bold text-nuit">Maîtrise d'ouvrage</h3>
                <p class="mt-2 text-base leading-relaxed text-slate-600">
                    La Commission de la CEEAC assure la maîtrise d'ouvrage du projet. Elle définit les orientations
                    fonctionnelles, valide les règles de gestion de la dépense et garantit la conformité du système
                    aux exigences réglementaires et comptables de la Communauté.
                </p>
            </div>
            <div class="rounded-2xl border border-ciel-100 bg-surface p-6 shadow-sm sm:p-8">
                <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-ciel-50 text-royal">
                    <x-icon name="database" class="h-6 w-6" />
                </span>
                <h3 class="mt-4 text-lg font-bold text-nuit">Mise en œuvre</h3>
                <p class="mt-2 text-base leading-relaxed text-slate-600">
                    La Direction des Systèmes d'Information (DSI) de la Commission conduit la mise en œuvre technique
                    du système. Elle en assure le développement, l'exploitation, la sécurité, l'administration des
                    habilitations et l'assistance aux utilisateurs.
                </p>
            </div>
        </div>
    </section>

    {{-- ============================ CTA FINAL ============================ --}}
    <section class="mx-auto max-w-7xl px-4 pb-20 sm:px-6 lg:px-8">
        <x-public.cta title="Accédez à votre espace GESBUDEP"
            description="La connexion est réservée aux utilisateurs habilités par l'administrateur fonctionnel. Toute connexion est journalisée."
            secondary-label="Consulter l'aide" :secondary-href="route('help')" />
    </section>

@endsection
