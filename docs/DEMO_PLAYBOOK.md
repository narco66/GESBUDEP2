Playbook — Jeu d'essai complet pour démonstration

But: fournir un scénario end-to-end (besoin → engagement → réservation → liquidation → ordonnancement → paiement).

Pré-requis

- Base configurée et migrations exécutées.
- Exécuter les seeders de base :

```bash
php artisan migrate:fresh --seed
# ou, si vous voulez garder la prod-like DB, exécuter seulement les seeders nécessaires :
php artisan db:seed --class=DatabaseSeeder
php artisan db:seed --class=DemoUsersSeeder
```

Scénario automatisé via Tinker (commande PHP interactive). Collez les blocs suivants dans `php artisan tinker` ou exécutez via `php -r "..."`.

1) Créer un besoin et ses lignes (par un initiateur)

```php
use App\Models\Need;
use App\Models\NeedLine;
use App\Models\User;
use App\Models\BudgetLine;
use Illuminate\Support\Str;

$initiator = User::query()->where('username','initiateur')->first();
$exercise = App\Models\Exercise::current();
$bl = BudgetLine::query()->first(); // sélectionne une imputation existante

$need = Need::query()->create([
  'exercise_id' => $exercise->id,
  'organization_unit_id' => $initiator->assignments()->first()->organization_unit_id ?? null,
  'requester_id' => $initiator->id,
  'reference' => 'NEED-'.Str::upper(Str::random(6)),
  'subject' => 'Démonstration: achat matériel',
  'estimated_amount' => 1000000,
  'currency_id' => $bl->currency_id,
  'status' => 'draft',
]);

$line = NeedLine::query()->create([
  'need_id' => $need->id,
  'item_type' => 'goods',
  'description' => 'Ordinateur portable pour démonstration',
  'quantity' => 1,
  'unit_price' => 1000000,
  'estimated_amount' => 1000000,
  'budget_line_id' => $bl->id,
]);

$need->update(['status' => 'approved']);
$need->refresh();

```

2) Créer l'engagement à partir du besoin (service CommitmentService)

```php
$tp = App\Models\ThirdParty::query()->first();
$commitmentService = app(App\Services\Expenditure\CommitmentService::class);
$c = $commitmentService->createFromNeed($need->fresh(), $tp->id, $initiator->id);
$c->update(['reference' => 'ENG-DEMO-1']);
```

3) Réserver le crédit (réservation)

```php
$commitmentService->reserveAll($c->fresh(), $initiator->id);
```

4) Valider / viser l'engagement (par le contrôleur financier)

```php
$checker = User::query()->where('username','controleur.financier')->first();
app(App\Services\Expenditure\CommitmentService::class)->approve($c->fresh(), $checker->id);
```

5) Créer une liquidation, ordonnancement et paiement (liquidation → payment)

```php
$liquidationService = app(App\Services\Expenditure\LiquidationService::class);
$liq = $liquidationService->createFromCommitment($c->fresh(), ['gross_amount' => 1000000, 'reference' => 'LIQ-DEMO']);

// valider liquidation
$liquidationService->validate($liq->fresh());

$orderService = app(App\Services\Expenditure\PaymentOrderService::class);
$order = $orderService->createFromLiquidation($liq->fresh(), $initiator->id);
$orderService->transmit($order->fresh()); // selon implémentation: émettre/transmettre

$paymentService = app(App\Services\Expenditure\PaymentService::class);
$payment = $paymentService->execute($order->fresh(), ['amount' => 1000000], $initiator->id);
```

Vérifications et rapports

- Vérifier les écritures au grand livre :

```bash
php artisan tinker
>>> App\Models\BudgetLedgerEntry::query()->where('source_type', App\Models\Commitment::class)->get();
```

- Rapports : utiliser l'interface ou les rapports existants (ex. `BudgetLedgerReport`).

Remarques

- Les services appelés ci‑dessus existent dans le projet ; adaptez les appels si vous avez personnalisé l'API des services.
- Si une étape échoue (validation, workflow), vérifiez les prérequis : exercise ouvert, lignes budgétaires disponibles, tiers (`ThirdParty`) créé.

Besoin d'une version scriptée (artisan command ou seeder) ? Je peux générer un seeder `DemoDatasetSeeder` qui exécute automatiquement ce scénario de bout en bout.
