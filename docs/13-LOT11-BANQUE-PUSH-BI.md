# Lot 11 — Connecteur bancaire, notifications push & BI avancée

## Périmètre livré

### 11A — Connecteur bancaire réel

| Composant | Détail |
|-----------|--------|
| `MockBankConnector` | Driver par défaut — simule l'API banque en dev |
| `HttpBankConnector` | Appels REST vers API banque (BICEC/BEAC) |
| `BankSyncService` | Orchestration sync + rapprochement |
| Commande | `php artisan bank:sync` |
| Planification | Quotidien 06:00 (`routes/console.php`) |
| UI admin | `/administration/integrations/connecteur-banque` |
| Webhook banque | `POST /api/v1/webhooks/bank` avec signature HMAC |

**Variables `.env` :**

```
BANK_CONNECTOR_DRIVER=mock|http
BANK_CONNECTOR_URL=https://api.banque.example/v1
BANK_CONNECTOR_API_KEY=
BANK_WEBHOOK_SECRET=
```

**Webhook banque — payload :**

```json
{
  "transactions": [
    { "bank_reference": "VIR-XXX", "amount": 12700000 }
  ]
}
```

Header : `X-Bank-Signature` = HMAC-SHA256 du body avec `BANK_WEBHOOK_SECRET`.

### 11B — Notifications push navigateur

| Composant | Détail |
|-----------|--------|
| Table `push_subscriptions` | Abonnements par utilisateur |
| `WebPushService` | Envoi via `minishlink/web-push` v9 (VAPID) |
| Canal `WebPushChannel` | Intégré à `WorkflowPendingNotification` |
| Service Worker | `public/sw.js` |
| Activation | `/profil` → « Activer les notifications push » |
| Commande | `php artisan webpush:vapid` — génère les clés VAPID |

**Variables `.env` :**

```
VAPID_PUBLIC_KEY=
VAPID_PRIVATE_KEY=
VAPID_SUBJECT=mailto:admin@ceeac.int
```

### 11C — BI avancée

| Composant | Route / détail |
|-----------|----------------|
| Dashboard analytique | `/bi/analytique` |
| `BiAnalyticsService` | Tendances, top fournisseurs, sources financement, goulots workflow |
| Rapport RPT-BI-01 | Tendances de dépense (catalogue reporting) |
| API | `GET /api/v1/analytics/summary`, `/analytics/trends` |

Permission : `bi.view` (décideur, administrateur)

### 11D — Permissions ajoutées

```
bi.view
bank.connector.manage
```

## Checklist UAT

### Connecteur bancaire
- [ ] Configurer `BANK_CONNECTOR_DRIVER=http` + URL/API key
- [ ] Lancer sync manuelle depuis `/administration/integrations/connecteur-banque`
- [ ] Vérifier journal d'intégrations après sync
- [ ] Tester webhook banque avec signature HMAC

### Push
- [ ] `php artisan webpush:vapid` → copier clés dans `.env`
- [ ] Activer push depuis `/profil`
- [ ] Déclencher rappel workflow → notification push reçue

### BI
- [ ] Consulter `/bi/analytique` — graphiques tendances
- [ ] API `GET /api/v1/analytics/summary` avec token Sanctum
- [ ] Rapport RPT-BI-01 dans le catalogue reporting

## Tests

```bash
php artisan test
```

Tests Lot 11 : `tests/Feature/Lot11Test.php`

## État global GESBUDEP

| Lot | Contenu | Statut |
|-----|---------|--------|
| Lots 0–10 | Socle complet | ✅ |
| **Lot 11** | Banque, push, BI avancée | ✅ |
