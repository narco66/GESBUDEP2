@extends('layouts.public')
@section('title', 'Aide')
@section('content')

    {{-- ============================ HERO ============================ --}}
    <section class="border-b border-ciel-100 bg-ciel-50">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
            <x-public.section-title :level="1" eyebrow="Aide &amp; support"
                title="Obtenir de l'aide sur GESBUDEP"
                description="Retrouvez la procédure d'obtention d'un compte, les réponses aux questions fréquentes et le moyen de contacter le support de la Direction des Systèmes d'Information." />
        </div>
    </section>

    {{-- ============================ OBTENIR UN COMPTE ============================ --}}
    <section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
        <div class="grid gap-12 lg:grid-cols-2 lg:items-start">
            <div class="max-w-3xl">
                <x-public.section-title eyebrow="Accès au système"
                    title="Obtenir un compte" />
                <div class="mt-6 space-y-4 text-base leading-relaxed text-slate-600">
                    <p>
                        L'accès à GESBUDEP est strictement réservé aux agents habilités de la Commission de la CEEAC.
                        Il n'existe pas d'auto-inscription : aucun compte ne peut être créé directement depuis la page
                        de connexion.
                    </p>
                    <p>
                        L'ouverture d'un accès relève d'une procédure d'habilitation conduite par l'administrateur
                        fonctionnel, sur la base des fonctions réellement exercées par l'agent dans la chaîne de la
                        dépense. Les droits attribués sont limités au strict nécessaire (principe du moindre privilège).
                    </p>
                </div>
            </div>

            <ol class="space-y-4">
                @foreach ([
                    ['Formuler la demande', 'Le responsable hiérarchique adresse une demande d\'habilitation à l\'administrateur fonctionnel, en précisant le service, la fonction et le rôle attendu de l\'agent.'],
                    ['Instruire et valider', 'L\'administrateur fonctionnel vérifie la demande, contrôle la compatibilité des rôles (séparation des fonctions) et détermine le profil d\'accès approprié.'],
                    ['Créer le compte', 'Le compte est créé et rattaché à l\'exercice budgétaire en cours. Les identifiants sont transmis à l\'agent par un canal sécurisé.'],
                    ['Première connexion', 'À la première connexion, l\'agent définit son mot de passe personnel. Toute connexion est journalisée dans la piste d\'audit.'],
                ] as $i => [$t, $d])
                    <li class="flex items-start gap-4 rounded-xl border border-ciel-100 bg-surface p-4 shadow-sm">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-royal text-sm font-bold text-white">{{ $i + 1 }}</span>
                        <div>
                            <p class="font-bold text-nuit">{{ $t }}</p>
                            <p class="mt-0.5 text-sm leading-relaxed text-slate-600">{{ $d }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- ============================ FAQ ============================ --}}
    <section class="bg-ciel-50 py-16">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <x-public.section-title eyebrow="Questions fréquentes"
                title="Foire aux questions"
                description="Les réponses aux principales questions des utilisateurs sur l'accès et le fonctionnement de GESBUDEP."
                center />

            <div class="mt-12 space-y-3" x-data="{ open: null }">
                @php
                    $faq = [
                        ['Comment obtenir un accès à GESBUDEP ?', 'L\'accès est attribué par l\'administrateur fonctionnel à la suite d\'une demande d\'habilitation formulée par votre responsable hiérarchique. Il n\'existe pas d\'auto-inscription. Reportez-vous à la section « Obtenir un compte » ci-dessus.'],
                        ['Qu\'est-ce qu\'un exercice budgétaire ?', 'L\'exercice budgétaire correspond à l\'année de gestion à laquelle se rattachent les crédits, les engagements et les dépenses. Les référentiels et les budgets sont versionnés par exercice afin de garantir la cohérence des données et la comparabilité historique. Chaque dossier est rattaché à un exercice donné.'],
                        ['Quels sont les statuts d\'un dossier de dépense ?', 'Un dossier de dépense évolue au fil de la chaîne : expression de besoins, engagement, liquidation (service fait), ordonnancement puis paiement. À chaque étape, le dossier peut être en préparation, soumis au visa, validé ou rejeté. Les changements de statut sont horodatés et attribués à leur auteur.'],
                        ['Quelles pièces justificatives dois-je fournir ?', 'Les pièces attendues dépendent de la nature de la dépense et de l\'étape concernée : expression de besoins, devis ou marché, bon de commande, procès-verbal de service fait, facture et pièces de paiement. Elles sont déposées dans la gestion électronique documentaire et rattachées au dossier tout au long de la chaîne.'],
                        ['Comment fonctionne une délégation de signature ?', 'Une délégation de signature permet à un agent habilité d\'exercer, pour une période déterminée, les prérogatives de visa d\'un titulaire (par exemple en cas d\'absence). Elle est encadrée, tracée et limitée dans le temps ; les actes signés par délégation restent pleinement journalisés au nom du délégataire.'],
                        ['Que faire en cas de mot de passe oublié ?', 'Utilisez le lien de réinitialisation disponible sur la page de connexion, ou contactez le support de la DSI. Pour des raisons de sécurité, ne communiquez jamais votre mot de passe à un tiers : aucun agent de la DSI ne vous le demandera.'],
                        ['Comment est assurée la traçabilité des opérations ?', 'Toutes les actions significatives (connexions, créations, modifications, validations, rejets) sont enregistrées dans une piste d\'audit inaltérable, avec l\'identité de l\'auteur, la date et l\'heure. Cette journalisation garantit l\'auditabilité de bout en bout et la responsabilité de chaque intervenant.'],
                        ['Qui contacter en cas de problème ?', 'Pour toute difficulté technique ou fonctionnelle, adressez-vous au support de la Direction des Systèmes d\'Information à l\'aide du formulaire de contact ci-dessous. Précisez votre service, la nature du problème et, le cas échéant, la référence du dossier concerné.'],
                    ];
                @endphp

                @foreach ($faq as $i => [$q, $a])
                    @php $n = $i + 1; @endphp
                    <div class="overflow-hidden rounded-xl border border-ciel-100 bg-surface shadow-sm">
                        <h3>
                            <button type="button"
                                @click="open = open === {{ $n }} ? null : {{ $n }}"
                                :aria-expanded="(open === {{ $n }}).toString()"
                                aria-controls="faq-panel-{{ $n }}"
                                id="faq-btn-{{ $n }}"
                                class="focus-ring flex w-full items-center justify-between gap-4 px-5 py-4 text-left">
                                <span class="text-base font-semibold text-nuit">{{ $q }}</span>
                                <x-icon name="chevron-down" class="h-5 w-5 shrink-0 text-royal transition-transform duration-200"
                                    x-bind:class="open === {{ $n }} ? 'rotate-180' : ''" />
                            </button>
                        </h3>
                        <div x-show="open === {{ $n }}" x-collapse x-cloak
                            id="faq-panel-{{ $n }}" role="region" aria-labelledby="faq-btn-{{ $n }}">
                            <p class="border-t border-ciel-100 px-5 py-4 text-sm leading-relaxed text-slate-600">{{ $a }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============================ FORMULAIRE DE CONTACT SUPPORT ============================ --}}
    <section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
        <div class="grid gap-12 lg:grid-cols-2 lg:items-start">
            <div class="max-w-3xl">
                <x-public.section-title eyebrow="Nous contacter"
                    title="Contacter le support de la DSI"
                    description="Vous n'avez pas trouvé de réponse à votre question ? Adressez votre demande au support de la Direction des Systèmes d'Information à l'aide du formulaire ci-contre." />

                <div class="mt-8 space-y-4">
                    <x-public.profile-card icon="briefcase" role="Direction des Systèmes d'Information (DSI)">
                        Commission de la CEEAC — Libreville, République gabonaise.
                    </x-public.profile-card>
                    <x-public.profile-card icon="clock" role="Traitement des demandes">
                        Les demandes sont traitées durant les heures ouvrables. Merci de décrire précisément le
                        problème rencontré pour accélérer sa prise en charge.
                    </x-public.profile-card>
                    <x-public.profile-card icon="key" role="Sécurité">
                        Ne communiquez jamais votre mot de passe. Aucun agent de la DSI ne vous le demandera.
                    </x-public.profile-card>
                </div>
            </div>

            <div class="rounded-2xl border border-ciel-100 bg-surface p-6 shadow-sm sm:p-8">
                @if (session('support_success'))
                    <div class="mb-6">
                        <x-alert variant="success">{{ session('support_success') }}</x-alert>
                    </div>
                @endif

                <form method="POST" action="{{ route('help.contact') }}" class="space-y-5">
                    @csrf
                    <x-form.input label="Nom et prénom" name="nom" required icon="user"
                        placeholder="Ex. NGUEMA Jean" value="{{ old('nom') }}" autocomplete="name" />

                    <x-form.input label="E-mail institutionnel" name="email" type="email" required icon="user"
                        placeholder="prenom.nom@ceeac-eccas.org" value="{{ old('email') }}" autocomplete="email" />

                    <x-form.input label="Sujet" name="sujet" required icon="clipboard"
                        placeholder="Ex. Demande d'habilitation, incident de connexion…" value="{{ old('sujet') }}" />

                    <x-form.textarea label="Message" name="message" required rows="6" :maxlength="1500"
                        placeholder="Décrivez votre demande : service concerné, nature du problème, référence de dossier le cas échéant.">{{ old('message') }}</x-form.textarea>

                    <div class="pt-1">
                        <x-button type="submit" variant="primary" icon="arrow-right" class="w-full sm:w-auto">
                            Envoyer ma demande
                        </x-button>
                    </div>

                    <p class="text-xs leading-relaxed text-slate-600">
                        Les informations transmises sont utilisées uniquement pour le traitement de votre demande de
                        support. Consultez la <a href="{{ route('privacy') }}" class="focus-ring rounded font-semibold text-royal hover:text-royal-700">politique de confidentialité</a>.
                    </p>
                </form>
            </div>
        </div>
    </section>

@endsection
