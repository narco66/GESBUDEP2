# Lot 10 — Performance réelle, intégrations avancées & gouvernance utilisateur

## Périmètre livré

### 10A — Profil utilisateur & MFA self-service

| Composant | Route / détail |
|-----------|----------------|
| Mon profil | `/profil` |
| Modification nom affiché | Livewire `Profile\Settings` |
| Changement mot de passe | Validation mot de passe actuel |
| Activation MFA TOTP | QR code + clé manuelle |
| Désactivation MFA | Code TOTP requis |
| API MFA | `POST /api/v1/auth/login` — champ `mfa_code`, réponse `403 mfa_required` |

Lien depuis l'avatar dans l'en-tête.

### 10B — Suivi performance M14–M15 (planifié vs réalisé)

| Composant | Détail |
|-----------|--------|
| `actual_cost` sur `pap_items` | Coût réalisé par activité PAP |
| Table `indicator_values` | Saisie des réalisations d'indicateurs |
| Permission | `performance.manage` |
| Rôle | `responsable_se` |
| Écarts | Planifié − réalisé (PAP et indicateurs) |

Route : `/suivi/performance`

### 10C — Hub intégrations bancaires

| Composant | Route / détail |
|-----------|----------------|
| Table `integration_logs` | Traçabilité inbound/outbound |
| Journal intégrations | `/administration/integrations` |
| Import relevé CSV | `/administration/integrations/import-releve` |
| Webhook générique | `POST /api/v1/webhooks/{provider}` |
| Rapprochement auto | Match `bank_reference` → statut `reconciled` |

Format CSV : `référence_bancaire,montant`

Permissions : `integrations.view`, `integrations.manage`

### 10D — API v1 étendue

| Endpoint | Méthode |
|----------|---------|
| `/liquidations` | GET |
| `/payment-orders` | GET |
| `/webhooks/{provider}` | POST (public, throttled) |

OpenAPI synchronisé dans `docs/openapi.yaml`.

### 10E — TB exécutif enrichi

| Amélioration | Détail |
|--------------|--------|
| Barre d'exécution | Disponible / Engagé / Payé (% du révisé) |
| Barres par structure | Taux de paiement par direction |

Route : `/dashboard/executif`

### 10F — Mobile & PWA légère

| Composant | Détail |
|-----------|--------|
| Menu hamburger | Sidebar coulissante (< lg) |
| Overlay mobile | Fermeture au clic extérieur |
| `manifest.json` | Installation écran d'accueil |

### 10G — Rôles CDC complémentaires

| Rôle | Permissions clés |
|------|------------------|
| `responsable_se` | `performance.manage`, PAP, indicateurs |
| `consultant` | Lecture seule étendue |

## Permissions ajoutées

```
performance.manage
integrations.view, integrations.manage
```

## Checklist UAT

### Profil & MFA
- [ ] Accéder à `/profil` depuis l'avatar
- [ ] Activer MFA, se déconnecter, se reconnecter avec code TOTP
- [ ] API : login sans `mfa_code` → `403 mfa_required`

### Performance
- [ ] Saisir un coût réalisé PAP (rôle responsable_se ou admin)
- [ ] Enregistrer une réalisation d'indicateur
- [ ] Vérifier les écarts planifié/réalisé

### Intégrations
- [ ] Consulter le journal d'intégrations
- [ ] Importer un CSV relevé bancaire
- [ ] Tester webhook : `POST /api/v1/webhooks/bank`

### Mobile
- [ ] Ouvrir sur mobile — menu hamburger fonctionnel
- [ ] Installer PWA (Chrome → Ajouter à l'écran d'accueil)

## Tests automatisés

```bash
php artisan test
```

Tests Lot 10 : `tests/Feature/Lot10Test.php`

## État global GESBUDEP

| Lot | Contenu | Statut |
|-----|---------|--------|
| Lots 0–9 | Socle complet | ✅ |
| **Lot 10** | Performance, intégrations, profil, mobile | ✅ |
