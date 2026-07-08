# Lot 7 — Workflow, GED, Notifications & Compléments

## Périmètre livré

### M16 — Workflow paramétrable

| Composant | Description |
|-----------|-------------|
| `WorkflowService` | Instances, actions, timeline |
| `WorkflowCoordinator` | Orchestration statuts + workflow + SoD + notifications |
| `StatusHistoryService` | Historique dans `status_histories` |
| `SodService` | Contrôle ségrégation des tâches (`sod_conflicts`) |
| Modèles | `WorkflowModel`, `WorkflowStep`, `WorkflowInstance`, `WorkflowAction` |
| Seeder | `WorkflowSeeder` — WF-NEED, WF-COMMITMENT, WF-LIQUIDATION, WF-PAYMENT-ORDER |
| UI | Composant `<x-workflow-timeline>` sur fiches besoin/engagement |

**Intégration** : `NeedService`, `CommitmentService`, `LiquidationService`, `PaymentOrderService`

### M17 — GED documentaire

| Composant | Description |
|-----------|-------------|
| `DocumentService` | Upload, versioning SHA-256, liaison entité |
| Modèles | `DocumentType`, `Document`, `DocumentVersion`, `DocumentLink` |
| Seeder | `DocumentTypeSeeder` — DEVIS, BC, FACTURE, PV_RECEPTION… |
| UI | `DocumentAttachments` (pièces jointes sur fiches) |
| Admin | `/administration/documents` |

### M18 — Notifications

| Composant | Description |
|-----------|-------------|
| Table | `notifications` (Laravel database channel) |
| `WorkflowPendingNotification` | Alerte validation en attente |
| UI | Cloche Livewire dans le header |

### Compléments (7D)

| Fonctionnalité | Route |
|----------------|-------|
| Fiche besoin (wizard) | `/depense/besoins/{need}` |
| Fiche engagement (wizard) | `/depense/engagements/{commitment}` |
| Certificat engagement PDF | `/depense/engagements/{id}/certificat` |
| Gestion tokens API | `/administration/tokens-api` |

## Permissions ajoutées

```
workflow.view, documents.view, documents.upload, documents.manage
commitments.print, api.tokens.manage
```

## Modèles workflow par défaut

| Code | Étapes |
|------|--------|
| WF-NEED | Brouillon → Soumission → Validation |
| WF-COMMITMENT | Info → Réservation → Juridique → Comptable → Validation |
| WF-LIQUIDATION | Service fait → Validation |
| WF-PAYMENT-ORDER | Brouillon → Émission |

## Conflits SoD (seeder)

- Initiateur ↔ Contrôleur financier (validation besoin/engagement)
- Gestionnaire crédits ↔ Comptable
- Ordonnateur ↔ Comptable

## État global GESBUDEP

| Lot | Contenu | Statut |
|-----|---------|--------|
| Lots 0–6 | Socle + chaîne dépense + API | ✅ |
| **Lot 7** | Workflow, GED, Notifications | ✅ |

## Lot 8 — Conformité maquettes & sécurité

Documentation : `docs/10-LOT8-CONFORMITE-SECURITE.md`
