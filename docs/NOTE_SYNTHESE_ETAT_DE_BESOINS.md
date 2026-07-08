# Note de synthèse — Mise en conformité du processus « État de Besoins »

**Application :** GESBUDEP — Commission de la CEEAC
**Module :** Expression / État de Besoins (chaîne de la dépense)
**Objet :** Compte rendu consolidé du projet d'audit, de correction et de mise en conformité (8 lots)
**Date d'édition :** 04/07/2026
**Statut :** ✅ Terminé — 8 lots livrés · suite de tests verte (91 tests / 194 assertions)

---

## 1. Contexte et objet

Le module « État de Besoins » constitue la porte d'entrée de la chaîne de la dépense
(Besoin → Engagement → Liquidation → Ordonnancement → Paiement). Un audit fonctionnel,
technique, métier, UX, documentaire, sécuritaire et organisationnel a été conduit à partir
de la spécification de processus et du modèle de formulaire interactif.

L'audit a révélé des écarts de conformité (sécurité, workflow, données, documentation) qui
ont été **corrigés progressivement** selon un plan en **8 lots**, chacun accompagné de tests
de non-régression et validé par l'exécution complète de la suite.

**Principes directeurs respectés à chaque lot :**
- Implémentation réelle des corrections (et non un simple rapport d'audit) ;
- **Aucune donnée existante supprimée silencieusement** : suppressions logiques (soft-delete),
  migrations **additives et réversibles** (`down()` systématique) ;
- Séparation des fonctions (SoD) : le demandeur ne valide pas son propre dossier ;
- Périmètre organisationnel appliqué systématiquement (anti-IDOR horizontal) ;
- Stabilité garantie : la chaîne de la dépense existante n'a subi aucune régression.

---

## 2. Synthèse par lot

### Lot 1 — Sécurité & fondations données
- **Anti-IDOR** : toutes les mutations de besoin par identifiant passent désormais par un
  filtre de périmètre organisationnel (`scopeNeeds`) — soumission, validation, rejet, édition,
  ouverture de la fiche, sélection à l'engagement. Un besoin hors périmètre déclenche un 404.
- **Fondations données** (migration additive réversible) : intégrité référentielle
  (clés étrangères PAP / ligne budgétaire / valideur en `nullOnDelete`), jalons du cycle de vie
  (`submitted_at`, `approved_at`, `validated_by`, `current_step`, `version`), suppression
  logique des lignes de besoin (conservation de l'historique).
- Adoption de l'énumération `NeedStatus` (source canonique des statuts).

### Lot 2 — Workflow multi-niveaux & statuts
- Machine à états complète : `brouillon → soumis → en revue (N1) → approuvé`, avec
  **boucle de retour pour correction**, **rejet motivé** et **annulation** par le demandeur.
- **Séparation des fonctions** : le demandeur ne peut ni réviser, ni valider, ni retourner,
  ni rejeter son besoin ; le réviseur de niveau 1 ne peut pas être le valideur final (N1 ≠ N2).
- Motifs de retour/rejet obligatoires et tracés dans l'historique des statuts.
- Écrans : édition des besoins retournés, actions de cycle de vie, modale de motif.

### Lot 3 — Lignes riches, imputation & calculs
- Lignes enrichies : **unité de mesure** et **imputation budgétaire par ligne** (une ligne
  peut être imputée sur une ligne budgétaire distincte, à défaut hérite de l'en-tête).
- **Calculs serveur centralisés** : le montant de chaque ligne est recalculé côté serveur
  (quantité × prix unitaire), jamais repris du client ; le total du besoin en découle.
- L'imputation par ligne est reportée à l'engagement (cohérence chaîne aval).

### Lot 4 — PAP / hors-PAP & cadre RBM
- Rattachement PAP **dérivé** de l'imputation (et non re-saisi) : la ligne budgétaire porte,
  ou non, une activité du Plan d'Actions Prioritaires. Le besoin est classé **PAP**, **hors-PAP**
  ou **mixte** — cohérent par construction avec la consolidation budgétaire globale.
- Exposition du cadre de résultats (activité, résultat parent, indicateurs) et filtre/synthèse
  PAP / hors-PAP dans la liste.

### Lot 5 — Pièces GED & versionnage immuable
- **Versionnage immuable** : ajout de versions en mode *write-once* (les versions antérieures
  ne peuvent être ni modifiées ni supprimées) ; historique intégralement conservé.
- **Téléchargement contrôlé** : permission + périmètre + **contrôle d'intégrité SHA-256** +
  **journalisation d'audit** (piste inviolable) + diffusion depuis un stockage privé.
- Contrôle des types de fichiers (liste blanche) et anti-IDOR à l'attachement.

### Lot 6 — Assistant en 9 étapes
- Écran de consultation du besoin étendu à **9 étapes** cohérentes : identification,
  PAP & RBM, imputation, lignes, synthèse financière (montant en toutes lettres,
  répartition PAP/hors-PAP), justification, pièces GED, circuit de validation (historique),
  soumission & décision. Navigation libre et bornée, aide contextuelle par étape.

### Lot 7 — Documents PDF
- **Fiche d'expression de besoin** officielle au format PDF (2 pages) : identification,
  imputation, rattachement PAP/RBM, détail des lignes, synthèse financière ;
  annexe traçabilité (historique des statuts, pièces GED, **empreinte de vérification + QR code**).
- Accès sécurisé (permission + périmètre) ; boutons d'impression dans la fiche et la liste.

### Lot 8 — Notifications, consolidation & reporting
- **Rapport de consolidation des besoins** (par structure × rattachement PAP/hors-PAP/mixte,
  avec ligne de total), intégré au catalogue de reporting et exportable CSV/PDF.
- **Notifications de décision** au demandeur (approbation / retour / rejet, multicanal :
  base, e-mail, notification push) — en complément des alertes « action requise » déjà
  adressées aux valideurs.

---

## 3. Conformité aux exigences

| Exigence | État | Preuve |
|----------|:----:|--------|
| Validation serveur & politiques d'accès | ✅ | `scopeNeeds` sur toutes les mutations ; autorisations par permission |
| Périmètre organisationnel (anti-IDOR) | ✅ | Résolution scopée besoins + documents + fiche PDF |
| Stockage privé, URL contrôlées, MIME, SHA-256 | ✅ | Lot 5 : disque privé, liste blanche, empreinte, route contrôlée |
| Audit des téléchargements | ✅ | Journalisation via la piste d'audit hash-chaînée |
| Séparation des fonctions (demandeur ≠ valideur) | ✅ | Lot 2 : contrôles SoD N1 ≠ N2 ≠ demandeur |
| Aucune suppression silencieuse de données | ✅ | Soft-delete + migrations additives réversibles |
| Sauvegarde & plan de retour arrière | ✅ | Chaque migration fournit un `down()` complet |
| Intégration PAP / budget / RBM / GED / workflow / reporting | ✅ | Lots 3–8 |
| Documents officiels (PDF) | ✅ | Lot 7 : fiche PDF vérifiable (empreinte + QR) |
| Notifications & consolidation | ✅ | Lot 8 |

---

## 4. Éléments de preuve

- **Suite de tests automatisés** : progression 53 → 66 → 70 → 75 → 83 → 84 → 87 → **91 tests**
  (194 assertions), verte à chaque lot. Couverture : anti-IDOR, machine à états, SoD,
  calculs serveur, classification PAP, GED (immuabilité, intégrité, périmètre, audit),
  assistant, génération PDF, consolidation, notifications.
- **Migrations réversibles** ajoutées : renforcement des besoins ; enrichissement des lignes.
  Aucune migration destructive ; le socle de données réel (référentiels, budget consolidé
  40,3 Md) est régénérable par `migrate:fresh --seed`.
- **Qualité de code** : formatage Pint appliqué sur l'ensemble des fichiers modifiés.

---

## 5. Recommandations pour le déploiement

1. **Sauvegarde préalable** de la base de production avant application des deux migrations
   additives (elles n'altèrent aucune donnée existante mais la sauvegarde reste la règle).
2. **Application des migrations** en fenêtre de maintenance, puis vérification de la suite de tests.
3. **Reseed du workflow** (idempotent) pour prendre en compte les étapes multi-niveaux WF-NEED.
4. **Plan de retour arrière** : chaque migration est réversible (`migrate:rollback`).
5. **Habilitations** : vérifier l'affectation des rôles (initiateur, contrôleur financier)
   et des périmètres organisationnels, dont dépend l'application effective de la SoD et du scoping.

---

## 6. Conclusion

Le processus « État de Besoins » est **mis en conformité avec la spécification**. Les écarts
identifiés à l'audit (sécurité, workflow, données, documentation, reporting) ont été corrigés,
testés et intégrés à l'écosystème existant sans régression. Le module est prêt à l'usage,
sous réserve des étapes de déploiement ci-dessus.

*Document produit par l'équipe technique GESBUDEP — pour validation hiérarchique.*
