@extends('layouts.public')
@section('title', 'Politique de confidentialité')
@section('content')

    {{-- ============================ HERO ============================ --}}
    <section class="border-b border-ciel-100 bg-ciel-50">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
            <x-public.section-title :level="1" eyebrow="Protection des données"
                title="Politique de confidentialité"
                description="La présente politique décrit les données traitées dans GESBUDEP, les finalités poursuivies, les durées de conservation, les mesures de sécurité mises en œuvre et les droits reconnus aux utilisateurs." />
            <p class="mt-4 text-sm text-slate-600">Dernière mise à jour : 2 juillet 2026.</p>
        </div>
    </section>

    {{-- ============================ CONTENU ============================ --}}
    <section class="mx-auto max-w-3xl px-4 py-16 sm:px-6 lg:px-8">
        <div class="space-y-12">

            <div>
                <h2 class="text-2xl font-bold text-nuit">1. Données collectées</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        Dans le cadre de la gestion de la chaîne de la dépense, GESBUDEP traite un ensemble limité de
                        données à caractère personnel et professionnel, strictement nécessaires à son fonctionnement :
                    </p>
                    <ul class="space-y-3">
                        @foreach ([
                            ['user', 'Données d\'identité', 'Nom, prénom, service de rattachement, fonction et rôle attribué dans la chaîne de la dépense.'],
                            ['briefcase', 'E-mail institutionnel', 'Adresse de messagerie professionnelle, utilisée pour l\'identification et les communications liées au système.'],
                            ['clock', 'Journaux de connexion', 'Date, heure et éléments techniques des connexions (identifiant de session, données de traçabilité).'],
                            ['flow', 'Actions dans l\'application', 'Opérations réalisées sur les dossiers : créations, modifications, validations, rejets et changements de statut.'],
                        ] as [$ic, $t, $d])
                            <li class="flex items-start gap-4 rounded-xl border border-ciel-100 bg-surface p-4 shadow-sm">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-ciel-50 text-royal">
                                    <x-icon :name="$ic" class="h-5 w-5" />
                                </span>
                                <div>
                                    <p class="font-bold text-nuit">{{ $t }}</p>
                                    <p class="mt-0.5 text-sm leading-relaxed text-slate-600">{{ $d }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <p>
                        Le système ne collecte aucune donnée sans lien avec l'exécution de la dépense et le pilotage de
                        la performance de la Commission.
                    </p>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">2. Finalités du traitement</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>Les données sont traitées pour les seules finalités suivantes :</p>
                    <ul class="list-disc space-y-2 pl-5 marker:text-royal">
                        <li><span class="font-semibold text-nuit">Exécution de la dépense :</span> conduite des opérations de la chaîne, de l'expression des besoins jusqu'au paiement.</li>
                        <li><span class="font-semibold text-nuit">Sécurité du système :</span> authentification des utilisateurs, prévention et détection des accès et usages non autorisés.</li>
                        <li><span class="font-semibold text-nuit">Contrôle et audit :</span> vérification de la régularité des opérations, contrôle interne et reddition des comptes.</li>
                        <li><span class="font-semibold text-nuit">Pilotage et performance :</span> suivi de l'exécution budgétaire et mesure de l'atteinte des résultats.</li>
                    </ul>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">3. Journalisation et piste d'audit</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        Toutes les actions significatives réalisées dans GESBUDEP sont enregistrées dans une piste
                        d'audit. Chaque enregistrement associe l'action à l'identité de son auteur, à sa date et à son
                        heure. Cette journalisation est conçue pour être inaltérable et garantit la traçabilité de bout
                        en bout du cycle de vie des dossiers.
                    </p>
                    <p>
                        La piste d'audit constitue un élément essentiel du dispositif de contrôle interne et de
                        responsabilité des acteurs. Elle ne peut être consultée que par les utilisateurs habilités à
                        cet effet, dans le respect de leurs attributions.
                    </p>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">4. Durée de conservation</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        Les données sont conservées pendant la durée nécessaire à l'accomplissement des finalités pour
                        lesquelles elles sont traitées, puis pendant les délais imposés par les obligations comptables,
                        financières et d'archivage applicables à la Commission.
                    </p>
                    <p>
                        Les données relatives aux opérations de la dépense et à la piste d'audit sont conservées
                        conformément aux règles de conservation des documents budgétaires et comptables. Les comptes des
                        agents dont les fonctions prennent fin sont désactivés, leurs droits d'accès étant révoqués sans
                        délai.
                    </p>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">5. Droits des utilisateurs</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        Dans les limites prévues par la réglementation applicable et sous réserve des obligations de
                        conservation et d'intégrité de la piste d'audit, chaque utilisateur peut :
                    </p>
                    <ul class="list-disc space-y-2 pl-5 marker:text-royal">
                        <li>accéder aux données le concernant et en obtenir communication ;</li>
                        <li>demander la rectification de données inexactes ou incomplètes le concernant ;</li>
                        <li>être informé du traitement de ses données et de ses finalités.</li>
                    </ul>
                    <p>
                        Le droit à l'effacement ne s'applique pas aux données dont la conservation est requise à des
                        fins de contrôle, d'audit ou en vertu d'obligations légales et comptables. Toute demande peut
                        être adressée au support de la Direction des Systèmes d'Information.
                    </p>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">6. Sécurité des données</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        La Commission met en œuvre les mesures techniques et organisationnelles appropriées pour
                        protéger les données contre la perte, l'altération et l'accès non autorisé :
                    </p>
                    <ul class="space-y-3">
                        @foreach ([
                            ['key', 'Chiffrement', 'Protection des échanges et des données sensibles par des mécanismes de chiffrement adaptés.'],
                            ['users', 'Contrôle d\'accès', 'Habilitations nominatives, séparation des fonctions et principe du moindre privilège.'],
                            ['eye', 'Surveillance et journalisation', 'Traçabilité des accès et des actions, détection des anomalies et des tentatives d\'accès non autorisé.'],
                            ['database', 'Sauvegarde et intégrité', 'Sauvegardes régulières et mesures visant à préserver l\'intégrité et la disponibilité des données.'],
                        ] as [$ic, $t, $d])
                            <li class="flex items-start gap-4 rounded-xl border border-ciel-100 bg-surface p-4 shadow-sm">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-ciel-50 text-royal">
                                    <x-icon :name="$ic" class="h-5 w-5" />
                                </span>
                                <div>
                                    <p class="font-bold text-nuit">{{ $t }}</p>
                                    <p class="mt-0.5 text-sm leading-relaxed text-slate-600">{{ $d }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">7. Contact</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        Pour toute question relative à la présente politique de confidentialité ou à l'exercice de vos
                        droits, vous pouvez contacter la Direction des Systèmes d'Information (DSI) de la Commission de
                        la CEEAC.
                    </p>
                </div>
                <div class="mt-6">
                    <x-public.profile-card icon="briefcase" role="Direction des Systèmes d'Information (DSI)">
                        Commission de la CEEAC — Libreville, République gabonaise. Adressez votre demande via la page
                        <a href="{{ route('help') }}" class="focus-ring rounded font-semibold text-royal hover:text-royal-700">Aide &amp; support</a>.
                    </x-public.profile-card>
                </div>
            </div>

        </div>
    </section>

@endsection
