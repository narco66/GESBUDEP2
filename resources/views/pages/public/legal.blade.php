@extends('layouts.public')
@section('title', 'Mentions légales')
@section('content')

    {{-- ============================ HERO ============================ --}}
    <section class="border-b border-ciel-100 bg-ciel-50">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
            <x-public.section-title :level="1" eyebrow="Informations légales"
                title="Mentions légales"
                description="Les présentes mentions légales précisent l'identité de l'éditeur de GESBUDEP, les conditions d'hébergement et d'utilisation du système ainsi que les règles applicables à son accès." />
            <p class="mt-4 text-sm text-slate-600">Dernière mise à jour : 2 juillet 2026.</p>
        </div>
    </section>

    {{-- ============================ CONTENU ============================ --}}
    <section class="mx-auto max-w-3xl px-4 py-16 sm:px-6 lg:px-8">
        <div class="space-y-12">

            <div>
                <h2 class="text-2xl font-bold text-nuit">1. Éditeur</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        Le système GESBUDEP est édité par la Commission de la Communauté Économique des États de
                        l'Afrique Centrale (CEEAC), organe exécutif de la Communauté.
                    </p>
                    <p>
                        La mise en œuvre technique et l'exploitation du système sont assurées par la Direction des
                        Systèmes d'Information (DSI) de la Commission.
                    </p>
                    <ul class="mt-2 space-y-1.5 rounded-xl border border-ciel-100 bg-ciel-50 p-5 text-sm text-nuit">
                        <li><span class="font-semibold">Éditeur :</span> Commission de la CEEAC</li>
                        <li><span class="font-semibold">Service responsable :</span> Direction des Systèmes d'Information (DSI)</li>
                        <li><span class="font-semibold">Siège :</span> Libreville, République gabonaise</li>
                        <li><span class="font-semibold">Contact :</span> support de la DSI via la page <a href="{{ route('help') }}" class="focus-ring rounded font-semibold text-royal hover:text-royal-700">Aide</a></li>
                    </ul>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">2. Directeur de la publication</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        La responsabilité éditoriale du système relève de l'autorité en charge de la Direction des
                        Systèmes d'Information de la Commission de la CEEAC, agissant sous l'autorité du Président de
                        la Commission. Le directeur de la publication veille à la conformité du contenu diffusé et au
                        respect des présentes mentions légales.
                    </p>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">3. Hébergement</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        Le système est hébergé sur une infrastructure placée sous le contrôle de la Commission de la
                        CEEAC ou d'un prestataire agréé par celle-ci. Les données sont conservées sur des serveurs
                        administrés par la Direction des Systèmes d'Information, dans le respect des exigences de
                        sécurité applicables aux systèmes de gestion des finances publiques.
                    </p>
                    <p>
                        Les coordonnées précises de l'hébergement peuvent être communiquées, sur demande motivée,
                        auprès du support de la DSI.
                    </p>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">4. Propriété intellectuelle</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        L'ensemble des éléments composant GESBUDEP — architecture logicielle, code source, interfaces,
                        bases de données, contenus, dénomination, logos et signes distinctifs — est la propriété
                        exclusive de la Commission de la CEEAC ou fait l'objet d'une licence d'utilisation à son profit.
                    </p>
                    <p>
                        Toute reproduction, représentation, modification, extraction ou réutilisation, totale ou
                        partielle, de ces éléments, par quelque procédé que ce soit, sans autorisation écrite préalable
                        de la Commission, est interdite et susceptible de constituer une contrefaçon engageant la
                        responsabilité de son auteur.
                    </p>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">5. Conditions d'utilisation</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        L'utilisation de GESBUDEP est réservée à un usage strictement professionnel, dans le cadre des
                        missions confiées à chaque agent. Chaque utilisateur s'engage à utiliser le système
                        conformément à sa destination, à la réglementation en vigueur et aux règles internes de la
                        Commission.
                    </p>
                    <p>
                        L'utilisateur est responsable de la confidentialité de ses identifiants de connexion et des
                        opérations effectuées sous son compte. Il s'interdit toute tentative d'accès non autorisé, toute
                        altération du fonctionnement du système et toute utilisation frauduleuse ou détournée des données.
                    </p>
                    <p>
                        Tout manquement aux présentes conditions peut entraîner la suspension de l'accès, sans préjudice
                        des sanctions administratives, disciplinaires ou judiciaires susceptibles d'être engagées.
                    </p>
                </div>
            </div>

            <div>
                <h2 class="text-2xl font-bold text-nuit">6. Accès réservé aux personnes habilitées</h2>
                <div class="mt-4 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        L'accès à GESBUDEP est réservé aux agents dûment habilités par l'administrateur fonctionnel de
                        la Commission. Il n'existe aucune procédure d'auto-inscription. Les droits d'accès sont
                        attribués selon le rôle de chaque agent dans la chaîne de la dépense et selon le principe du
                        moindre privilège.
                    </p>
                    <p>
                        Toute connexion et toute action réalisées dans le système sont journalisées et conservées à des
                        fins de sécurité, de contrôle interne et d'audit. En accédant au système, l'utilisateur reconnaît
                        avoir pris connaissance de ces mentions légales et de la
                        <a href="{{ route('privacy') }}" class="focus-ring rounded font-semibold text-royal hover:text-royal-700">politique de confidentialité</a>,
                        et en accepter les termes.
                    </p>
                </div>
            </div>

        </div>
    </section>

@endsection
