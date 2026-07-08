@extends('layouts.public')
@section('title', 'Accueil')
@section('content')

    {{-- ============================ HERO ============================ --}}
    <section class="relative overflow-hidden bg-linear-to-br from-nuit via-royal-700 to-royal text-white">
        <div class="pointer-events-none absolute inset-0 opacity-20" aria-hidden="true"
             style="background-image: radial-gradient(circle at 20% 20%, #5b9be0 0, transparent 45%), radial-gradient(circle at 80% 60%, #1e6fd0 0, transparent 40%);"></div>
        <div class="relative mx-auto grid max-w-7xl items-center gap-12 px-4 py-20 sm:px-6 lg:grid-cols-2 lg:px-8 lg:py-28">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-bold uppercase tracking-wide text-ciel">
                    <x-icon name="check-circle" class="h-4 w-4" /> Commission de la CEEAC
                </span>
                <h1 class="mt-5 text-4xl font-extrabold leading-tight tracking-tight sm:text-5xl">
                    Maîtriser la dépense,<br><span class="text-ciel">prouver la performance</span>
                </h1>
                <p class="mt-5 max-w-xl text-lg leading-relaxed text-white/80">
                    GESBUDEP couvre l'intégralité de la chaîne de la dépense publique — de l'expression de besoins
                    au paiement — et relie l'exécution budgétaire au suivi de la performance, dans un cadre sécurisé
                    et auditable.
                </p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('login') }}" class="focus-ring inline-flex items-center justify-center gap-2 rounded-lg bg-white px-6 py-3 text-sm font-bold text-royal shadow-sm transition hover:bg-ciel-50">
                        <x-icon name="logout" class="h-4 w-4" /> Accéder à mon espace
                    </a>
                    <a href="#chaine" class="focus-ring inline-flex items-center justify-center gap-2 rounded-lg border border-white/30 px-6 py-3 text-sm font-bold text-white transition hover:bg-white/10">
                        Découvrir la chaîne <x-icon name="arrow-right" class="h-4 w-4" />
                    </a>
                </div>
            </div>

            {{-- Visuel abstrait de la chaîne --}}
            <div class="hidden lg:block" aria-hidden="true">
                <div class="rounded-3xl border border-white/15 bg-white/5 p-6 backdrop-blur">
                    <div class="flex items-center justify-between border-b border-white/10 pb-3">
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full bg-ciel"></span>
                            <span class="text-xs font-bold text-white/70">Tableau de bord exécutif</span>
                        </div>
                        <span class="text-xs text-white/50">Exercice 2026</span>
                    </div>
                    <div class="mt-4 grid grid-cols-3 gap-3">
                        @foreach ([['Engagé','38 %','bg-ciel'],['Liquidé','25 %','bg-bleu'],['Payé','21 %','bg-white']] as [$l,$v,$c])
                            <div class="rounded-xl bg-white/10 p-3">
                                <p class="text-[10px] uppercase text-white/60">{{ $l }}</p>
                                <p class="mt-1 text-lg font-extrabold text-white">{{ $v }}</p>
                                <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-white/15">
                                    <div class="h-full {{ $c }}" style="width: {{ $v }}"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-4 flex items-center gap-1.5">
                        @foreach (['document','briefcase','clipboard','currency','bank','chart'] as $i => $ic)
                            <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-white/10 text-ciel"><x-icon :name="$ic" class="h-4 w-4" /></span>
                            @if ($i < 5)<x-icon name="chevron-right" class="h-3.5 w-3.5 text-white/30" />@endif
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ============================ BANDEAU DE CONFIANCE ============================ --}}
    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <x-public.trust-bar :items="[
            ['value' => '22', 'label' => 'modules intégrés (M01–M22)'],
            ['value' => '6', 'label' => 'étapes de la chaîne de la dépense'],
            ['value' => '100 %', 'label' => 'piste d\'audit de bout en bout'],
            ['value' => 'N', 'label' => 'gestion par exercice budgétaire'],
        ]" />
    </section>

    {{-- ============================ LA CHAÎNE DE LA DÉPENSE ============================ --}}
    <section id="chaine" class="scroll-mt-20 bg-ciel-50 py-20">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <x-public.section-title eyebrow="Le cœur du système" title="La chaîne de la dépense, de bout en bout"
                description="Chaque dépense suit un circuit normé, contrôlé à chaque étape, avec des visas horodatés et une traçabilité complète." center />
            <div class="mt-12">
                <x-public.step-chain :steps="[
                    ['num' => '1', 'icon' => 'document', 'color' => 'royal', 'title' => 'Expression de besoins', 'text' => 'Formalisation et validation du besoin, rattaché au budget et au plan de performance.'],
                    ['num' => '2', 'icon' => 'briefcase', 'color' => 'bleu', 'title' => 'Engagement', 'text' => 'Réservation des crédits et engagement juridique et comptable après contrôle de disponibilité.'],
                    ['num' => '3', 'icon' => 'clipboard', 'color' => 'ciel', 'title' => 'Liquidation', 'text' => 'Constatation du service fait et calcul du montant dû, pièces justificatives à l\'appui.'],
                    ['num' => '4', 'icon' => 'currency', 'color' => 'or', 'title' => 'Ordonnancement', 'text' => 'Ordre de payer émis et visé par l\'ordonnateur, transmis au comptable.'],
                    ['num' => '5', 'icon' => 'bank', 'color' => 'royal', 'title' => 'Paiement', 'text' => 'Décaissement et rapprochement bancaire, avec référence de paiement tracée.'],
                    ['num' => '6', 'icon' => 'chart', 'color' => 'nuit', 'title' => 'Suivi & performance', 'text' => 'Reporting, exécution budgétaire et mesure de la performance (RBM/GAR).'],
                ]" />
            </div>
        </div>
    </section>

    {{-- ============================ FONCTIONNALITÉS ============================ --}}
    <section id="fonctionnalites" class="scroll-mt-20 py-20">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <x-public.section-title eyebrow="Fonctionnalités" title="Un système intégré, du référentiel au reporting"
                description="Vingt-deux modules couvrant la planification, l'exécution et le contrôle de la dépense publique." center />
            <div class="mt-12 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                <x-public.feature-card icon="database" color="royal" title="Référentiels &amp; budget">Nomenclatures, sources de financement, structure organisationnelle et budget versionnés par exercice.</x-public.feature-card>
                <x-public.feature-card icon="document" color="bleu" title="Expression de besoins">Saisie, workflow de validation et rattachement au plan annuel de performance.</x-public.feature-card>
                <x-public.feature-card icon="briefcase" color="ciel" title="Engagements &amp; réservation">Réservation de crédits, engagement juridique et comptable avec contrôle de disponibilité.</x-public.feature-card>
                <x-public.feature-card icon="clipboard" color="or" title="Liquidation &amp; service fait">Constatation du service fait, décompte des montants et gestion des pièces.</x-public.feature-card>
                <x-public.feature-card icon="bank" color="royal" title="Ordonnancement &amp; paiement">Émission des ordres de payer, paiements et rapprochement bancaire.</x-public.feature-card>
                <x-public.feature-card icon="chart" color="bleu" title="Suivi budgétaire &amp; financier">Tableaux de bord, états d'exécution et restes à payer en temps réel.</x-public.feature-card>
                <x-public.feature-card icon="academic" color="ciel" title="Performance (RBM/GAR)">Cadres logiques, indicateurs et mesure de l'atteinte des résultats.</x-public.feature-card>
                <x-public.feature-card icon="folder" color="nuit" title="GED &amp; piste d'audit">Gestion électronique documentaire et journal d'audit inaltérable.</x-public.feature-card>
            </div>
        </div>
    </section>

    {{-- ============================ CONTRÔLE & CONFORMITÉ ============================ --}}
    <section class="bg-nuit py-20 text-white">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="grid gap-12 lg:grid-cols-2 lg:items-center">
                <div>
                    <x-public.section-title light eyebrow="Contrôle &amp; conformité" title="La confiance par le contrôle"
                        description="GESBUDEP intègre les garanties attendues d'un système de gestion des finances publiques : chaque acte est contrôlé, tracé et attribuable." />
                    <p class="mt-6 text-sm text-white/60">
                        Conception alignée sur les bonnes pratiques de gestion des finances publiques et de sécurité de l'information
                        (référentiels PEFA, COSO, ISO&nbsp;27001).
                    </p>
                </div>
                <ul class="space-y-4">
                    @foreach ([
                        ['users', 'Séparation des fonctions (SoD)', 'Initiation, contrôle et validation confiés à des acteurs distincts, sans cumul de rôles incompatibles.'],
                        ['currency', 'Disponibilité des crédits en temps réel', 'Tout engagement est bloqué en l\'absence de crédits suffisants sur la ligne budgétaire.'],
                        ['check-circle', 'Workflows de validation à visas horodatés', 'Chaque décision est enregistrée avec son auteur, sa date et son heure.'],
                        ['eye', 'Auditabilité de bout en bout', 'Journal d\'audit inaltérable retraçant l\'ensemble du cycle de vie des dossiers.'],
                        ['database', 'Référentiels versionnés par exercice', 'Nomenclatures et budgets figés par exercice pour garantir la cohérence historique.'],
                    ] as [$ic, $t, $d])
                        <li class="flex items-start gap-4 rounded-xl border border-white/10 bg-white/5 p-4">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-ciel/20 text-ciel"><x-icon :name="$ic" class="h-5 w-5" /></span>
                            <div>
                                <p class="font-bold text-white">{{ $t }}</p>
                                <p class="mt-0.5 text-sm text-white/70">{{ $d }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    {{-- ============================ PROFILS UTILISATEURS ============================ --}}
    <section class="py-20">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <x-public.section-title eyebrow="Profils utilisateurs" title="Chacun agit selon son habilitation"
                description="Les droits d'accès sont attribués par l'administrateur fonctionnel selon le rôle de chaque agent dans la chaîne." center />
            <div class="mx-auto mt-12 grid max-w-5xl gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-public.profile-card icon="document" role="Initiateur / Gestionnaire">Exprime les besoins et prépare les dossiers de dépense.</x-public.profile-card>
                <x-public.profile-card icon="check-circle" role="Contrôleur financier">Vérifie la régularité et la disponibilité des crédits.</x-public.profile-card>
                <x-public.profile-card icon="briefcase" role="Ordonnateur">Engage la dépense et émet les ordres de payer.</x-public.profile-card>
                <x-public.profile-card icon="bank" role="Comptable public">Exécute les paiements et le rapprochement bancaire.</x-public.profile-card>
                <x-public.profile-card icon="eye" role="Auditeur / Contrôle interne">Consulte la piste d'audit et les historiques de statuts.</x-public.profile-card>
                <x-public.profile-card icon="chart" role="Décideur / Responsable">Suit l'exécution et la performance via les tableaux de bord.</x-public.profile-card>
            </div>
        </div>
    </section>

    {{-- ============================ CTA FINAL ============================ --}}
    <section class="mx-auto max-w-7xl px-4 pb-20 sm:px-6 lg:px-8">
        <x-public.cta title="Accédez à votre espace GESBUDEP"
            description="La connexion est réservée aux utilisateurs habilités. Toute connexion est journalisée."
            secondary-label="Besoin d'aide ?" :secondary-href="route('help')" />
    </section>

@endsection
