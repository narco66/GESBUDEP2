# GESBUDEP — Design System & Plan de refonte

> ## Avancement de la refonte
> | Phase | Objet | Statut |
> |---|---|---|
> | 0 | Audit + design system + matrice | ✅ Terminée |
> | 1 | Socle : tokens `@theme`, layout maître, 37 composants, `/design/showcase`, Inter, Chart.js, QR | ✅ Terminée |
> | 2 | 24 écrans **avec maquette** (lots 2.1→2.5) | ✅ Terminée |
> | 3 | ~20 écrans **sans maquette** (Administration, wizards, transverse, widgets, login) | ✅ Terminée |
> | 4 | **PDF** : dossier d'engagement 4 pages (certificat, fiche, 2 annexes) + 6 états budgétaires, en-tête institutionnel, visas, QR d'authenticité, montant en lettres | ✅ Terminée |
> | — | Passe d'enrichissement des contrôleurs (agrégats lecture seule) | ⏳ Optionnelle — dashboards déjà faits ; listes chaîne dépense / planification / besoins à compléter |
>
> **Vérification systématique par lot** : compilation Blade + build Vite + suite de tests (25/25) + rendu authentifié réel (HTTP 200) + scan « zéro couleur en dur ». Aucune logique métier modifiée (hors agrégats d'affichage en lecture seule, explicitement validés). Exemplaires PDF dans `design/pdf-exemples/`.

> **Statut initial : Livrable de la Phase 0.**
> Ce document fait la synthèse de l'analyse des **49 maquettes** (`design/maquettes/`) et des **4 modèles PDF** (`design/modeles-pdf/`), confrontés au **code existant** (Laravel 13 / Livewire 4 / Tailwind v4 / PostgreSQL 16). Il définit les *tokens*, la bibliothèque de composants, la matrice de correspondance écrans/maquettes et le plan de refonte lot par lot.
>
> **Aucune vue n'a été modifiée à ce stade.** La refonte ne démarre qu'après votre feu vert.

---

## 0. Contexte technique constaté

| Élément | Constat |
|---|---|
| Stack front | **Tailwind CSS v4** (config via `@theme` dans `resources/css/app.css`, **pas de `tailwind.config.js`**), Vite 8, Alpine (via Livewire), Livewire 4. |
| Layout actuel | `layouts/app.blade.php` + `partials/sidebar` + `partials/header` déjà en place (sidebar navy `#001529`, accent `#1890ff`). |
| Composants existants | `x-page-header`, `x-stat-card`, `x-status-badge`, `x-modal`, `x-wizard-stepper`, `x-workflow-timeline`. Fonctionnels mais **basiques**, avec **couleurs en dur** (`bg-[#001529]`, `bg-purple-600`, `bg-blue-600`) et faible fidélité aux maquettes. |
| Formatage | `App\Support\Format::money()/percent()` existe (format FR `1 234,56`). Aucune directive Blade. `config/app.php` : `locale = en` (à porter en `fr` côté affichage). |
| PDF | **DomPDF** (`barryvdh/laravel-dompdf`). 2 templates : `pdf/engagement-certificate.blade.php`, `reports/pdf.blade.php` — très en deçà des modèles fournis. **Aucune librairie QR** (les modèles PDF en affichent). |
| Charts | **Aucune librairie** de graphiques. Les maquettes en comportent massivement (donut, barres, ligne, aire, jauge, entonnoir). |
| Icônes | SVG inline de style Heroicons *outline*, dupliqués dans les vues. |

> **Écart majeur de nommage constaté dans les maquettes** : la marque oscille entre **« GESBUDEP »**, **« BUDGET-DEPENSE »** et **« BUDGET-DEPENSE »**. → **Arbitrage : on standardise sur `GESBUDEP`** (nom officiel du produit et des routes).

---

## 1. Tokens du design system

Tous les *tokens* seront centralisés dans `@theme` (`resources/css/app.css`, Tailwind v4). **Aucune couleur hexadécimale en dur dans les vues** : uniquement des classes issues des tokens (`bg-primary-600`, `text-danger-700`, `bg-navy`, …).

### 1.1 Couleurs

#### Marque & surfaces
| Token | Hex | Rôle |
|---|---|---|
| `navy` (900) | `#001529` | Sidebar, en-têtes de tableaux d'états, lignes TOTAL, `theme-color` PWA. |
| `navy-800` | `#012a4a` | Dégradé bas de sidebar, survols foncés. |
| `surface` | `#ffffff` | Cartes, feuilles de rapport. |
| `canvas` | `#f1f5f9` | Fond d'application (`bg-slate-100` actuel → token `canvas`). |
| `canvas-subtle` | `#f8fafc` | Lignes alternées de tableau, zones creuses. |
| `border` | `#e2e8f0` | Bordures de cartes, séparateurs. |
| `border-strong` | `#cbd5e1` | Contours d'inputs, ronds « en attente ». |

#### Primaire & texte
| Token | Hex | Rôle |
|---|---|---|
| `primary-700` | `#1d4ed8` | **Boutons primaires**, étape active, onglet actif, pagination active. |
| `primary-600` | `#2563eb` | Liens, codes cliquables, icônes bleues, série chart n°1. |
| `primary-500` | `#3b82f6` | Survols, accents clairs. |
| `title` | `#1e3a8a` | Titres de section / de rapport (bleu marine). |
| `ink` | `#0f172a` | Texte principal. |
| `ink-soft` | `#1e293b` | Texte courant. |
| `muted` | `#64748b` | Labels, texte secondaire. |
| `muted-soft` | `#94a3b8` | Texte tertiaire, placeholders. |

#### Sémantique (états)
| Token | Hex (600/700) | Fond pastel (100) | Rôle |
|---|---|---|---|
| `success` | `#16a34a` / `#15803d` | `#dcfce7` | Validé, actif, conforme, succès. |
| `warning` | `#f59e0b` / `#b45309` | `#fef3c7` | En cours, en attente, partiel, priorité moyenne. |
| `amber` | `#facc15` / `#a16207` | `#fef9c3` | Soumis, en révision, priorité (nuance jaune distincte du warning). |
| `danger` | `#dc2626` / `#b91c1c` | `#fee2e2` | Rejeté, indisponible, en retard, suppression, priorité haute. |
| `info` | `#2563eb` / `#1e40af` | `#dbeafe` | Bandeaux informatifs, en examen. |
| `violet` | `#7c3aed` / `#6d28d9` | `#ede9fe` | Réservé, en attente de signature, série chart. |
| `teal` | `#0d9488` / `#0f766e` | `#ccfbf1` | Taux d'exécution, 5ᵉ indicateur, série chart. |

#### Palette graphique (séries, ordre canonique)
`chart-1 #1d4ed8` · `chart-2 #16a34a` · `chart-3 #f59e0b` · `chart-4 #7c3aed` · `chart-5 #0d9488` · `chart-6 #ec4899` · `chart-7 #06b6d4` · `chart-8 #facc15`.

### 1.2 Typographie

- **Famille** : **Inter** (humaniste, chiffres tabulaires) — la plus proche des maquettes. Remplace `Instrument Sans`. **Auto-hébergée** (pas de CDN externe, contrainte PWA/offline).
- **Chiffres** : `font-variant-numeric: tabular-nums` sur toutes les colonnes de montants.

| Rôle | Taille / graisse |
|---|---|
| `display` (titre de rapport) | 24–28px / 800, souvent en capitales |
| `h1` (titre de page) | 22–24px / 700, `text-ink` |
| `h2` (titre de section carte) | 13–14px / 600, **uppercase**, `text-title` |
| `h3` | 16px / 600 |
| `body` | 14px / 400, `text-ink-soft` |
| `label` | 13px / 500, `text-muted` |
| `caption` | 11–12px / 400/500, `text-muted-soft` |
| KPI value | 20–28px / 800 |

### 1.3 Espacements, rayons, ombres, z-index

- **Grille d'espacement** : base 4px (échelle Tailwind standard). Gouttières de grille : `gap-4` (16px) / `gap-6` (24px). Padding cartes : `p-4`/`p-6`. Padding page : `p-4 lg:p-6`.
- **Rayons** : `rounded-lg` (8px) inputs/boutons ; `rounded-xl` (12px) cartes ; `rounded-full` badges/avatars/toggles.
- **Ombres** : `shadow-sm` cartes (défaut) ; `shadow-md` survol de carte cliquable ; `shadow-xl` sidebar & modales.
- **z-index** : `20` header sticky interne · `30` overlay mobile / header · `40` sidebar · `50` modales/toasts.

### 1.4 Iconographie

- **Bibliothèque unique : Heroicons** (outline pour la navigation et les actions, solid pour les pastilles d'icônes des stat-cards). Exposée via un composant `<x-icon name="…" />` (SVG inline, **aucune dépendance runtime**), pour éliminer la duplication actuelle.

---

## 2. Arbitrages sur les incohérences des maquettes

Les maquettes présentent des variations à harmoniser. Décisions retenues (à valider) :

| # | Incohérence observée | Décision |
|---|---|---|
| A | Marque « GESBUDEP » vs « BUDGET-DEPENSE ». | **GESBUDEP** partout. |
| B | « En examen » = **violet** (besoins) vs **bleu** (engagements). | **Bleu** (`info`). Le **violet** est réservé à **Réservé** / **En attente de signature**. |
| C | État « fait » du stepper = **teal** vs **vert**. | **Vert `success`** + coche, pour cohérence avec les badges « Validé/Complétée ». |
| D | « En cours » = tantôt **vert** (step actif), tantôt **orange** (statut). | Step **actif** = **bleu `primary`** ; statut métier « en cours/en attente » = **warning**. |
| E | Deux familles de *chrome* (header institutionnel riche vs topbar blanche applicative). | **Topbar blanche applicative** pour toutes les vues d'app ; l'**en-tête institutionnel CEEAC** est réservé aux **documents/aperçus de rapport** et aux **PDF**. |
| F | Bouton primaire tantôt **bleu roi**, tantôt **navy foncé**. | **Bleu roi `primary-700`** = action primaire. **Navy** = variante « officielle » optionnelle (`variant="navy"`) pour certains « Télécharger (PDF) ». |
| G | Erreurs de numérotation de timeline dans 2 maquettes (« 9 », « 5,5,7 »). | Ignorées (défauts de maquette). |
| H | Sidebar « Recettes », « Audit & Traçabilité » présentes en maquette mais **routes absentes**. | Conserver le menu tel quel ; entrées sans route → **désactivées** proprement (pas de lien mort). |

Tout autre écart de fidélité rencontré en Phase 2 sera consigné avec sa justification.

---

## 3. Bibliothèque de composants (cible)

Chaque composant sera documenté par un commentaire d'usage en tête de fichier et présenté sur `/design/showcase` (local uniquement).

### 3.1 Layout & navigation
- **`layouts/app`** — sidebar + topbar + zone contenu (fil d'Ariane, titre, actions). *(refonte de l'existant)*
- **`layouts/guest`** — login / mot de passe oublié. *(refonte)*
- **`layouts/pdf/*`** — en-tête institutionnel CEEAC + pied de page légal, pour les documents. *(nouveau)*
- **`x-sidebar`** — navy, sections repliables, item actif (fond `primary`), encart exercice, pied version. Entrées sans route désactivées. *(refonte)*
- **`x-topbar`** — burger (mobile), recherche globale, sélecteur d'exercice, cloche notifications (badge), aide, profil + rôle, déconnexion. *(refonte)*
- **`x-breadcrumb`** — fil d'Ariane (icône accueil + séparateurs `›`). *(nouveau, extrait de `page-header`)*
- **`x-page-header`** — titre + description + slot actions + breadcrumb. *(refonte)*

### 3.2 Contenu & données
- **`x-card`** — surface blanche `rounded-xl` ; slots `title` (uppercase `title`) / `actions` / contenu. Variante `report-section` (titre à filet).
- **`x-stat-card`** — 2 variantes : `icon-square` (dashboards) et `icon-circle` (listes) ; props `label, value, sub, color, icon, trend?, progress?`. *(refonte, généralisation)*
- **`x-chain-step-card`** — carte d'étape numérotée (01…05) reliée par flèches (vue d'ensemble chaîne). *(nouveau)*
- **`x-kpi-tile`** — tuile « Indicateurs clés » (icône + libellé + montant). *(nouveau)*
- **`x-table`** — en-tête (clair ou `navy` pour états), tri, survol de ligne, sélection (cases à cocher), cellule montant (droite, tabulaire), mini-barre de progression, ligne TOTAL, **pagination stylée** (« Affichage de X à Y sur Z » + pages), **état vide illustré**. *(nouveau)*
- **`x-toolbar`** — recherche + filtres (selects) + bouton Filtres + Réinitialiser/refresh. *(nouveau)*
- **`x-tabs`** — onglets (soulignement `primary` actif), ARIA. *(nouveau)*
- **`x-empty-state`** — icône + message + CTA optionnel. *(nouveau)*
- **`x-skeleton`** — placeholders de chargement (cartes, lignes, tableaux). *(nouveau)*
- **`x-attachments`** — liste de pièces jointes (icône type, nom, taille, télécharger). *(nouveau)*
- **`x-chart`** — conteneur graphique (donut, barres, ligne, aire, jauge, entonnoir) alimenté par la palette `chart-*`, avec `<noscript>`/fallback tableau. *(nouveau — voir décision §6)*

### 3.3 Statuts & badges
- **`x-badge`** — pilule générique `variant` (success/warning/amber/danger/info/violet/teal/neutral) + `size`.
- **`x-badge-statut`** — **statuts de la chaîne de la dépense** (mapping canonique ci-dessous). *(refonte de `x-status-badge`)*
- **`x-badge-type`** — PAP/Hors PAP, Interne/Externe, Bilatéral/Multilatéral/ONU, Administratif/Juridique/Comptable, formats PDF/XLSX/PPTX/CSV.

**Mapping canonique des statuts métier** (résout les incohérences B/C/D) :

| Statut | Libellé FR | Variante |
|---|---|---|
| `draft` | Brouillon | neutral (slate) |
| `submitted` | Soumis / Soumise | amber |
| `in_review` / `in_control` | En examen / En contrôle | info (bleu) |
| `arbitrated` | Arbitré | warning (orange) |
| `reserved` | Réservé | violet |
| `approved` / `validated` | Validé / Engagé | success |
| `liquidated` | Liquidé | teal |
| `ordered` | Ordonnancé | warning |
| `awaiting_signature` | En attente de signature | violet |
| `issued` | Émis | success |
| `mandated` | Mandaté | success |
| `paid` | Payé / Effectué | success (émeraude) |
| `rejected` | Rejeté / Rejetée | danger |
| `cancelled` | Annulé | danger (outline) |
| `pending` | En attente / En cours | warning |

*Palette d'étapes* (chevrons/KPI de progression, distincte des badges) : Adopté→bleu, Engagé→violet, Liquidé→teal, Ordonnancé→orange, Payé→vert.

### 3.4 Formulaires
- **`x-form.input`**, **`x-form.select`** (chevron), **`x-form.textarea`** (compteur de caractères), **`x-form.date`** (icône calendrier), **`x-form.montant`** (`NUMERIC(20,4)`, alignement droite, séparateurs de milliers, devise), **`x-form.radio-group`**, **`x-form.toggle`** (switch bleu), **`x-form.tag-select`** (chips supprimables + tag type), **`x-form.dropzone`** (glisser-déposer + parcourir + tableau de fichiers). Chacun gère **label + astérisque requis + aide + message d'erreur** sous le champ.
- **`x-form.section`** — titre de section (uppercase `title`) + grille de champs.

### 3.5 Boutons & retours d'action
- **`x-button`** — variantes `primary` (bleu roi) · `secondary`/`outline` · `ghost` · `danger` (+ `danger-outline` pour « Annuler ») · `success` (« Valider ») · `navy` (variante officielle) ; tailles `sm/md/lg` ; `icon` (gauche/droite) ; **état `loading`** (spinner + `wire:loading`) ; `disabled`.
- **`x-alert`** — bandeaux success/warning/danger/info (icône + message).
- **`x-toast`** — notifications éphémères (ARIA live), pilotées par événements Livewire.
- **`x-modal`** — recentrée, focus-trap, `esc`, tailles. *(refonte de l'existant)*
- **`x-confirm`** — confirmation des actions irréversibles (remplace `wire:confirm` brut).

### 3.6 Workflow
- **`x-wizard-stepper`** — horizontal numéroté (fait=vert+coche, actif=bleu, en attente=gris). *(refonte)*
- **`x-workflow-timeline`** — vertical (Complétée/En cours/En attente) + acteur + horodatage + badges ; alimenté par `WorkflowService`. *(refonte)*
- **`x-info-box`** — encart informatif bleu (icône info + texte « À savoir »).

### 3.7 Documents & rapports
- **`x-report.header`** — en-tête institutionnel CEEAC (logo `public/images/logo-ceeac.png`, intitulés officiels, bloc méta droite : code, date d'édition, exercice, période, devise, niveau, page) + **QR d'authenticité**.
- **`x-report.footer`** — pied légal (« Document officiel – GESBUDEP… », source, généré/imprimé par).
- **`x-report.filters-bar`** — bandeau « Filtres appliqués ».
- **`x-signature-block`** — blocs de visa (Contrôle Financier / Agent Comptable / Ordonnateur) : « Validé électroniquement », nom, horodatage, trait de signature.
- **`x-viewer-toolbar`** — barre de visionneuse d'aperçu (pagination, zoom, plein écran, télécharger, imprimer).

### 3.8 Directives / helpers de formatage
- **`@montant($v, $devise = 'FCFA')`** → `1 234 567,89 FCFA` (s'appuie sur `Format::money`).
- **`@dateFr($d)`** → `jj/mm/aaaa` ; **`@dateHeureFr($d)`** → `jj/mm/aaaa HH:mm`.
- **`@pourcent($v)`** → `12,34 %`.

---

## 4. Matrice de correspondance écrans / maquettes

**Statuts** : `M` = refonte **conforme à une maquette** · `E` = refonte **par extension** du design system (pas de maquette dédiée).

### 4.1 Tableau de bord
| # | Vue Livewire | Route | Maquette(s) | Typologie | Statut |
|---|---|---|---|---|---|
| 1 | `dashboard/index` | `dashboard` | `GESBUDEG_TB.png` | Tableau de bord | M |
| 2 | `dashboard/executive-index` | `dashboard.executive` | `…TABLEAU DE BORD EXECUTIF.png`, `…EXECUTIF 2.png`, `…RAPPORT TB EXECUTIF.png` | Tableau de bord (+ export PDF) | M |

### 4.2 Référentiels
| # | Vue | Route | Maquette | Typologie | Statut |
|---|---|---|---|---|---|
| 3 | `referentiels/nomenclature-index` | `referentiels.nomenclature` | `GESBUDEP-NOMENCLATURE-BUDGETAIRE.png` | Liste + arbre | M |
| 4 | `referentiels/funding-sources-index` | `referentiels.funding-sources` | `GESBUDEP-SOURCE-FINANCEMENT.png` | Liste | M |
| 5 | `referentiels/partners-index` | `referentiels.partners` | `GESBUDEP-PTF.png` | Liste | M |
| 6 | `referentiels/organization-index` | `referentiels.organization` | `GESBUDEP-STRUCTURE-ORGANISATIONNELLE.png` | Arbre maître-détail | M |

### 4.3 Planification & Performance
| # | Vue | Route | Maquette | Typologie | Statut |
|---|---|---|---|---|---|
| 7 | `planification/pap-index` | `planification.pap` | `GESBUDEP-PLAN-ANNUEL-DE-PERFORMANCE-PAP.png` | Arbre maître-détail | M |
| 8 | `planification/logical-frameworks-index` | `planification.cadres-logiques` | `GESBUDEP-CADRE-LOGIQUE.png` | Liste + détail | M |
| 9 | `planification/indicators-index` | `planification.indicateurs` | `GESBUDEP-INDICATEUR-PERFORMANCE.png` | Liste + détail à onglets | M |

### 4.4 Budget
| # | Vue | Route | Maquette | Typologie | Statut |
|---|---|---|---|---|---|
| 10 | `budget/exercises-index` (liste) | `budget.exercises` | `GESBUDEP-GESTION-EXERCICES-BUDGETAIRES.png` | Liste | M |
| 11 | `budget/exercises-index` (création) | `budget.exercises` (modal/form) | `GESBUDEP-GESTION-EXERCICES-BUDGETAIRES-CREATE.png` | Formulaire | M |
| 12 | `budget/lines-index` | `budget.lines` | `GESBUDEP-BUDGET-EXERCICE.png` | Arbre + détail + donut | M |
| 13 | `budget/movements-index` | `budget.movements` | *(aucune ; cf. état « Grand livre »)* | Liste | E |

### 4.5 Chaîne de la dépense
| # | Vue | Route | Maquette(s) | Typologie | Statut |
|---|---|---|---|---|---|
| 14 | `depense/overview` | `depense.overview` | `GESBUDEP TB CHAINE DE LA DEPENSE.png` | Tableau de bord | M |
| 15 | `besoins/index` | `depense.besoins` | `GESBUDEP EXPRESSION DE BESOINS.png`, `…CRUD EXPRESSION DE BESOINS.png` | Liste + détail | M |
| 16 | `besoins/wizard` | `depense.besoins.show` | `…CRUD NOUVELLE EXPRESSION…`, `…DETAILS PAR LIGNE.png`, `…ETAT DE BESOINS-DETAIL INFORMATION GENERAL.png` | Wizard + détail | M |
| 17 | `engagements/index` | `depense.engagements` | `GESBUDEP-ENGAGEMENT.png`, `…CRUD ENGAGEMENT.png` | Liste + détail | M |
| 18 | `engagements/wizard` | `depense.engagements.show` | `…CRUD NOUVEL ENGAGEMENT.png` (+ Réservation ×2, Juridique, Comptable, Validation & certificat), `fiche engagement.png` | Wizard 5 étapes + fiche | M |
| 19 | `liquidations/index` | `depense.liquidations` | `GESBUDEP LIQUIDATION.png` | Liste + dashboard | M |
| 20 | `liquidations/wizard` | `depense.liquidations.show` | *(aucune ; gabarit wizard engagement)* | Wizard | E |
| 21 | `ordonnancements/index` | `depense.ordonnancements` | `GESBUDEP ORDONNANCEMENT.png` | Liste + dashboard | M |
| 22 | `ordonnancements/wizard` | `depense.ordonnancements.show` | *(aucune ; gabarit wizard)* | Wizard | E |
| 23 | `paiements/index` | `depense.paiements` | `GESBUDEP-PAIEMENTS.png` | Liste + dashboard | M |
| 24 | `paiements/wizard` | `depense.paiements.show` | `GESBUDEP DETAIL PAIEMENT RAPPORT FINANCIER.png` (détail) | Wizard + fiche | M |

### 4.6 Reporting & États
| # | Vue | Route | Maquette(s) | Typologie | Statut |
|---|---|---|---|---|---|
| 25 | `reporting/catalog` | `reporting.index` | `GESBUDEP CATALOGUE DES RAPPORTS.png`, `GESBUDEP REPORTING ETATS.png` | Liste à onglets + widgets | M |
| 26 | `reporting/preview` | `reporting.preview` | `…APERCU DU RAPPORT.png`, `…SYNTHESE EXECUTIVE MENSUELLE.png`, `…SITUATION DES ENGAGEMENTS.png`, `…TABLEAU DES RESTES A PAYER.png`, `…ETAT DES PAIEMENTS.png`, `…RAPPORT SITUATION BUDGET INITIAL.png` | Visionneuse de rapport | M |
| 27 | `reporting/schedule` | `reporting.schedule` | `GESBUDEP PROGRAMMER UN RAPPORT.png` | Formulaire planificateur | M |
| 28 | `bi/analytics-dashboard` | `bi.analytics` | `GESBUDEP SYNTHESE EXECUTIVE.png` (proche) | Tableau de bord | M/E |
| 29 | `suivi/performance-index` | `suivi.performance` | `GESBUDEP-INDICATEUR-PERFORMANCE.png` (proche) | Liste + détail | E |
| 30 | `formation/index` | `formation` | *(aucune)* | Liste/contenu | E |

### 4.7 Administration (aucune maquette — extension)
| # | Vues | Routes | Typologie | Statut |
|---|---|---|---|---|
| 31–44 | `administration/*` : users, assignments, audit, status-history, documents (GED), roles, delegations, login-logs, api-tokens, imports, integration-logs, bank-connector, erp-connector, bank-import | `administration.*` | Listes / formulaires / panneaux | E |

### 4.8 Transverses (extension)
| # | Vue | Route | Typologie | Statut |
|---|---|---|---|---|
| 45 | `profile/settings` | `profile` | Formulaire à onglets | E |
| 46 | `auth/login` | `login` | Écran invité | E |
| 47 | `notifications/bell`, `global-search`, `shared/document-attachments` | (composants) | Widgets | E |

### 4.9 Documents PDF (Phase 4)
| # | Modèle | Template cible | Source de données |
|---|---|---|---|
| P1 | `01_Certificat_Engagement…pdf` | `pdf/engagement/certificate` | `EngagementCertificateController` |
| P2 | `02_Fiche_Detaillee_Engagement…pdf` | `pdf/engagement/fiche` | idem |
| P3 | `03_Annexe_Controles_et_Workflow…pdf` | `pdf/engagement/annexe-controles` | idem |
| P4 | `04_Annexe_Pieces_et_Tracabilite…pdf` | `pdf/engagement/annexe-pieces` | idem |
| P5 | États budgétaires (Exécution/chapitre, /ligne, /source, /structure, Grand livre, Budget initial, TB exécutif) | `pdf/reports/*` | `ReportExportController` |

> **Total : ~47 écrans applicatifs** (dont **~27 avec maquette**, **~20 par extension**) + **5 familles de documents PDF**.

---

## 5. Plan de refonte lot par lot

> Branche `refonte-design`, 1 commit par écran/composant, messages `design(scope): description`. Tests (Pest/PHPUnit) au vert après chaque lot. **Aucune modification de logique métier** sans validation préalable.

- **Phase 1 — Socle** *(POINT D'ARRÊT 1)*
  - Tokens `@theme` (couleurs, Inter auto-hébergée, rayons, ombres), directives `@montant/@dateFr/@pourcent`, refonte layout maître (sidebar/topbar/breadcrumb), bibliothèque de composants §3, **page `/design/showcase`** (locale uniquement).
- **Phase 2 — Écrans avec maquette** (par lots de 5, POINT D'ARRÊT à chaque lot)
  - Lot 2.1 : Tableaux de bord (1, 2, 14) + Référentiels listes (4, 5).
  - Lot 2.2 : Référentiels/Planif arbres & détails (3, 6, 7, 8, 9).
  - Lot 2.3 : Budget (10, 11, 12) + Besoins (15, 16).
  - Lot 2.4 : Engagements liste + wizard (17, 18) + Liquidations/Ordonnancements/Paiements listes (19, 21, 23).
  - Lot 2.5 : Paiement détail (24) + Reporting (25, 26, 27) + Synthèse BI (28).
- **Phase 3 — Écrans sans maquette** (extension) : Administration (31–44), wizards liq/ordo/paie (20, 22), mouvements (13), suivi/formation (29, 30), profil/login (45, 46), widgets (47).
- **Phase 4 — PDF** *(POINT D'ARRÊT 4)* : layout PDF commun (en-tête/pied), certificat + fiche + 2 annexes (P1–P4), états budgétaires (P5), génération QR.

---

## 6. Décisions sur les dépendances — ✅ VALIDÉES

| Besoin | Décision retenue | État |
|---|---|---|
| **Graphiques** (donut, barres, ligne, aire, jauge, entonnoir) | **Chart.js** (npm, bundlé par Vite, purge OK, sans framework) — exposé via `<x-chart>` / `resources/js/charts.js`, palette lue depuis les tokens `--color-chart-*`. | Installé (Phase 1) |
| **QR codes** dans les PDF | **`endroid/qr-code`** (PHP pur) → PNG base64 embarqué dans DomPDF. | Installé (Phase 1) — génération en Phase 4 |
| **Police Inter** | **Auto-hébergée** au build via `bunny('Inter', …)` (Vite). Aucun CDN runtime. | Intégrée (Phase 1) |

---

## 7. Definition of Done (rappel)

Un écran est terminé si : conforme à la maquette (ou au DS pour les extensions, écarts justifiés) · **zéro couleur/valeur en dur** (tokens + composants uniquement) · **4 états** gérés (données / vide / chargement / erreur) · textes FR + formats montants/dates conformes · contrastes AA + focus visible + clavier · responsive 1440/1024/768 · tests au vert · capture de vérification comparée.

---

### ✅ Prochaine étape

**Validez ce document** (et les décisions du §6) pour que je démarre la **Phase 1 — Socle technique**. Vous pouvez aussi me demander d'ajuster tout *token*, arbitrage (§2) ou priorité de lot avant de continuer.
