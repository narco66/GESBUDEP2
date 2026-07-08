{{-- Galerie du design system GESBUDEP — accessible uniquement en local (/design/showcase). --}}
<x-layouts.showcase>
    @php
        $section = fn ($t) => $t;
    @endphp

    <div class="mx-auto max-w-6xl space-y-12 p-6 lg:p-10">
        {{-- En-tête --}}
        <header class="border-b border-border pb-6">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/logo-ceeac.png') }}" alt="CEEAC" class="h-12 w-12 object-contain">
                <div>
                    <h1 class="text-2xl font-bold text-ink">Design System — GESBUDEP</h1>
                    <p class="text-sm text-muted">Galerie des composants (Phase 1). Voir <code class="rounded bg-canvas px-1">design/DESIGN_SYSTEM.md</code>.</p>
                </div>
            </div>
        </header>

        {{-- Palette --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">1 · Palette (tokens)</h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
                @foreach ([
                    'navy'=>'bg-navy','primary-700'=>'bg-primary-700','success-600'=>'bg-success-600','warning-500'=>'bg-warning-500',
                    'amber-500'=>'bg-amber-500','danger-600'=>'bg-danger-600','violet-600'=>'bg-violet-600','teal-600'=>'bg-teal-600',
                ] as $name => $cls)
                    <div class="overflow-hidden rounded-lg border border-border">
                        <div class="h-14 {{ $cls }}"></div>
                        <p class="px-2 py-1 text-[11px] text-muted">{{ $name }}</p>
                    </div>
                @endforeach
            </div>
            <p class="text-sm text-muted">Séries graphiques :</p>
            <div class="flex flex-wrap gap-2">
                @foreach (['chart-1','chart-2','chart-3','chart-4','chart-5','chart-6','chart-7','chart-8'] as $c)
                    <span class="h-8 w-8 rounded" style="background: var(--color-{{ $c }})"></span>
                @endforeach
            </div>
        </section>

        {{-- Boutons --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">2 · Boutons</h2>
            <div class="flex flex-wrap items-center gap-3">
                <x-button variant="primary" icon="plus">Nouvel engagement</x-button>
                <x-button variant="secondary" icon="upload">Importer</x-button>
                <x-button variant="ghost" icon="refresh">Réinitialiser</x-button>
                <x-button variant="success" icon="check">Valider</x-button>
                <x-button variant="danger" icon="x">Supprimer</x-button>
                <x-button variant="danger-outline">Annuler</x-button>
                <x-button variant="navy" icon="download">Télécharger (PDF)</x-button>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <x-button size="sm">Petit</x-button>
                <x-button size="md">Moyen</x-button>
                <x-button size="lg">Grand</x-button>
                <x-button loading>Chargement…</x-button>
                <x-button disabled>Désactivé</x-button>
                <x-button icon-trailing="chevron-right">Suivant</x-button>
            </div>
        </section>

        {{-- Badges --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">3 · Badges &amp; statuts</h2>
            <div class="flex flex-wrap gap-2">
                @foreach (['draft','submitted','in_review','reserved','approved','liquidated','ordered','paid','rejected','cancelled','pending'] as $s)
                    <x-badge-statut :status="$s" />
                @endforeach
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach (['pap','hors_pap','interne','externe','bilateral','onu','administratif','pdf','xlsx','pptx','haute','moyenne','faible'] as $t)
                    <x-badge-type :type="$t" />
                @endforeach
            </div>
        </section>

        {{-- Stat cards --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">4 · Cartes d'indicateurs</h2>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                <x-stat-card label="Budget adopté" value="85 450 000" sub="FCFA" color="primary" icon="bank" />
                <x-stat-card label="Engagé" value="32 560 750" sub="FCFA" color="success" icon="briefcase" trend="38,11 %" />
                <x-stat-card label="Liquidé" value="21 245 300" sub="FCFA" color="violet" icon="clipboard" />
                <x-stat-card label="Ordonnancé" value="19 875 600" sub="FCFA" color="warning" icon="document" />
                <x-stat-card label="Payé" value="18 230 450" sub="FCFA" color="teal" icon="check-circle" />
                <x-stat-card label="Restes à payer" value="1 645 150" sub="FCFA" color="danger" icon="clock" />
            </div>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <x-stat-card variant="square" label="Total exercices" value="8" sub="Exercices créés" color="primary" icon="calendar" />
                <x-stat-card variant="square" label="Taux d'exécution" value="34,61 %" color="teal" icon="chart" :progress="34.61" />
                <x-stat-card variant="square" label="En retard" value="12" sub="activités" color="danger" icon="exclamation" />
                <x-stat-card variant="square" label="Validés" value="72" color="success" icon="check-circle" />
            </div>
        </section>

        {{-- Chaîne + KPI --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">5 · Étapes chaîne de la dépense</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <x-chain-step-card number="01" label="Expression de besoins" value="126" color="primary" icon="document" arrow />
                <x-chain-step-card number="02" label="Engagements" value="98" color="violet" icon="briefcase" arrow />
                <x-chain-step-card number="03" label="Liquidations" value="64" color="teal" icon="clipboard" arrow />
                <x-chain-step-card number="04" label="Ordonnancements" value="52" color="warning" icon="document" arrow />
                <x-chain-step-card number="05" label="Paiements" value="48" color="success" icon="bank" />
            </div>
        </section>

        {{-- Alertes + info --}}
        <section class="space-y-3">
            <h2 class="text-lg font-semibold text-ink">6 · Alertes, info &amp; toasts</h2>
            <x-alert variant="success" title="Opération réussie">L'engagement a été enregistré avec succès.</x-alert>
            <x-alert variant="warning">3 liquidations sont en attente de constatation du service fait.</x-alert>
            <x-alert variant="danger" title="Erreur" dismissible>Le formulaire comporte des erreurs. Veuillez les corriger.</x-alert>
            <x-info-box title="À savoir">La réservation budgétaire sera effectuée à l'étape suivante.</x-info-box>
            <div class="flex flex-wrap gap-2">
                <x-button variant="secondary" x-on:click="$dispatch('toast', { type: 'success', message: 'Engagement enregistré.' })">Toast succès</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('toast', { type: 'danger', message: 'Une erreur est survenue.' })">Toast erreur</x-button>
            </div>
        </section>

        {{-- Formulaires --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">7 · Formulaires</h2>
            <x-card title="Informations générales" accent>
                <x-form.section title="Identité" :cols="2">
                    <x-form.input label="Code de l'exercice" name="code_demo" required placeholder="2026" />
                    <x-form.input label="Libellé" name="lib_demo" required placeholder="Exercice budgétaire 2026" icon="document" />
                    <x-form.date label="Période d'ouverture" name="date_demo" required />
                    <x-form.montant label="Montant engagé" name="montant_demo" required />
                    <x-form.select label="Statut" name="statut_demo" placeholder="Sélectionner…">
                        <option>En cours</option><option>Clôturé</option><option>À venir</option>
                    </x-form.select>
                    <x-form.radio-group label="Type d'engagement" name="type_demo"
                        :options="['administratif'=>'Administratif','juridique'=>'Juridique','comptable'=>'Comptable']" />
                </x-form.section>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-form.textarea label="Description" name="desc_demo" :maxlength="500" rows="3" />
                    <div class="space-y-4">
                        <x-form.toggle label="Définir comme exercice courant" name="cur_demo" description="Un seul exercice courant à la fois." />
                        <x-form.tag-select label="Tiers / Fournisseur" name="tiers_demo"
                            :items="[['label'=>'HP Afrique','type'=>'Fournisseur','value'=>1]]" />
                    </div>
                </div>
                <div class="mt-4">
                    <x-form.dropzone name="docs_demo" label="Documents de référence" multiple>
                        <x-empty-state icon="document" title="Aucun document ajouté" />
                    </x-form.dropzone>
                </div>
            </x-card>
        </section>

        {{-- Wizard --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">8 · Fil d'étapes (wizard)</h2>
            <x-card>
                <x-wizard-stepper :steps="['Informations générales','Réservation budgétaire','Pièces justificatives','Validation']" :current="2" />
            </x-card>
        </section>

        {{-- Table + pagination --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">9 · Tableau, toolbar &amp; pagination</h2>
            <x-card :padding="false">
                <x-toolbar>
                    <x-form.search placeholder="Rechercher un exercice…" />
                    <x-slot:filters>
                        <x-form.select><option>Statut : Tous</option></x-form.select>
                        <x-button variant="ghost" icon="filter">Filtres</x-button>
                    </x-slot:filters>
                </x-toolbar>
                <div class="overflow-x-auto">
                    <table class="gb-table">
                        <thead><tr><th>Exercice</th><th>Période</th><th>Statut</th><th class="num">Budget</th><th>Actions</th></tr></thead>
                        <tbody>
                            @foreach ([['2026','En cours','approved',85450000],['2025','Clôturé','closed',80100000],['2027','À venir','pending',0]] as $r)
                                <tr>
                                    <td class="font-semibold text-primary-700">{{ $r[0] }}</td>
                                    <td>01/01/{{ $r[0] }} – 31/12/{{ $r[0] }}</td>
                                    <td><x-badge-statut :status="$r[2]" /></td>
                                    <td class="num">@montant($r[3])</td>
                                    <td>
                                        <div class="flex gap-1">
                                            <x-button size="sm" variant="ghost" icon="eye" class="!p-2"></x-button>
                                            <x-button size="sm" variant="ghost" icon="pencil" class="!p-2"></x-button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            <tr class="total-row"><td colspan="3">TOTAL</td><td class="num">@montant(165550000)</td><td></td></tr>
                        </tbody>
                    </table>
                </div>
            </x-card>
            <x-empty-state icon="flow" title="Aucun engagement" description="Créez le premier engagement de l'exercice.">
                <x-button icon="plus">Nouvel engagement</x-button>
            </x-empty-state>
        </section>

        {{-- Graphiques --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">10 · Graphiques</h2>
            <div class="grid gap-4 lg:grid-cols-3">
                <x-card title="Exécution par source" accent>
                    <x-chart type="doughnut" :labels="['Ressources propres','Contributions États','PTF','Autres']"
                        :datasets="[['data'=>[45.2,28.7,18.4,7.7]]]" :height="240" />
                </x-card>
                <x-card title="Taux d'exécution par étape" accent>
                    <x-chart type="bar" :labels="['Adopté','Engagé','Liquidé','Ordonnancé','Payé']"
                        :datasets="[['label'=>'Taux','data'=>[100,38.11,24.88,23.27,21.34]]]" :height="240" />
                </x-card>
                <x-card title="Évolution mensuelle" accent>
                    <x-chart type="line" :labels="['Janv','Févr','Mars','Avr','Mai','Juin']"
                        :datasets="[
                            ['label'=>'Engagé','data'=>[8.2,10.1,11.6,13.4,14.8,14.4]],
                            ['label'=>'Payé','data'=>[5.3,6.5,7.4,8.6,10.1,10.1],'fill'=>true],
                        ]" :height="240" />
                </x-card>
            </div>
        </section>

        {{-- Skeletons --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">11 · Chargement (skeletons)</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-skeleton type="card" />
                <div class="rounded-xl border border-border bg-surface p-5 shadow-sm"><x-skeleton type="table" :lines="4" /></div>
                <div class="rounded-xl border border-border bg-surface p-5 shadow-sm"><x-skeleton :lines="5" /></div>
            </div>
        </section>

        {{-- Rapport --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-ink">12 · Aperçu de rapport</h2>
            <x-card :padding="true">
                <x-report.header title="État d'exécution budgétaire par chapitre"
                    subtitle="Exercice 2026 — Période du 01/01/2026 au 30/06/2026"
                    :meta="['Code rapport'=>'RPT-BUD-04','Date d\'édition'=>'12/06/2026 11:00','Devise'=>'FCFA','Page'=>'1 / 1']" />
                <div class="mt-4">
                    <x-report.filters-bar :filters="['Exercice'=>'2026','Devise'=>'FCFA','Structure'=>'Toutes','Niveau'=>'Opérationnel']" />
                </div>
                <div class="mt-4 grid gap-4 sm:grid-cols-4">
                    <x-kpi-tile label="Total budget révisé" value="150 750 000 FCFA" icon="wallet" color="success" />
                    <x-kpi-tile label="Total engagé" value="72 470 000 FCFA" icon="briefcase" color="primary" />
                    <x-kpi-tile label="Total payé" value="51 910 000 FCFA" icon="bank" color="teal" />
                    <x-kpi-tile label="Taux d'exécution" value="34,61 %" icon="chart" color="warning" />
                </div>
                <div class="mt-4 max-w-md space-y-2">
                    <x-progress :value="40.54" color="success" showValue />
                    <x-progress :value="24.88" color="warning" showValue />
                    <x-progress :value="14.53" color="danger" showValue />
                </div>
                <div class="mt-6">
                    <x-signature-block :signatures="[
                        ['role'=>'Contrôle Financier','name'=>'Marie NKODO','date'=>'12/06/2026 11:40','validated'=>true],
                        ['role'=>'Agent Comptable','name'=>'Jean MBENG','date'=>'12/06/2026 11:25','validated'=>true],
                        ['role'=>'Ordonnateur Principal','name'=>'Pierre NTAMA','date'=>'12/06/2026 12:05','validated'=>true],
                    ]" />
                </div>
                <x-report.footer generated-by="Narcisse ODOUA" printed-at="12/06/2026 11:15" />
            </x-card>
        </section>
    </div>
</x-layouts.showcase>
