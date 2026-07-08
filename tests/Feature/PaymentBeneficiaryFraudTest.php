<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\ThirdPartyBankAccount;
use App\Models\User;
use App\Services\Expenditure\BankAccountChangeService;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 3 « Paiement » — Contrôle du bénéficiaire / coordonnées bancaires + anti-fraude classé.
 */
class PaymentBeneficiaryFraudTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private User $ordonnateur;

    private User $accountant;

    private OrganizationUnit $org;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->ordonnateur = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'ordonnateur'))->firstOrFail();
        $this->accountant = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'comptable'))->firstOrFail();
        $this->exercise = Exercise::current();
        $this->org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
        $this->actingAs($this->manager);
    }

    private function issuedOrder(float $amount): PaymentOrder
    {
        $liq = $this->validatedLiquidation($amount);
        $svc = app(PaymentOrderService::class);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id);
        $svc->approve($order->fresh(), $this->ordonnateur->id);

        return $svc->emit($order->fresh(), $this->ordonnateur->id);
    }

    private function validatedLiquidation(float $amount): Liquidation
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-P3-'.(++$this->seq),
            'organization_unit_id' => $this->org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin', 'need_type' => 'services', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => $amount, 'estimated_amount' => $amount]],
        ], $this->manager->id);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->controller);
        app(NeedService::class)->approve($need->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $cmt = app(CommitmentService::class);
        $c = $cmt->createFromNeed($need->fresh(), $tp->id, $this->manager->id);
        $cmt->reserveAll($c->fresh(), $this->manager->id);
        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $c->third_party_id,
            'reference' => 'CTR-P3-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-P3'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Un bénéficiaire inactif/bloqué empêche la préparation du paiement. */
    public function test_blocked_beneficiary_blocks_preparation(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        ThirdParty::query()->where('code', 'FOUR-002')->update(['status' => 'blocked']);

        $this->expectException(ValidationException::class);
        $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
    }

    /** Un compte bancaire partagé par plusieurs tiers déclenche une alerte critique bloquante. */
    public function test_shared_account_blocks_preparation(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);

        // Un AUTRE tiers utilise le même IBAN → compte partagé (mule potentielle).
        $account = ThirdPartyBankAccount::query()->whereHas('thirdParty', fn ($q) => $q->where('code', 'FOUR-002'))->firstOrFail();
        $other = ThirdParty::query()->where('code', '!=', 'FOUR-002')->firstOrFail();
        ThirdPartyBankAccount::query()->create([
            'third_party_id' => $other->id,
            'bank_name' => $account->bank_name,
            'iban_or_account' => $account->iban_or_account,
            'currency_id' => $account->currency_id,
            'is_primary' => false,
            'status' => 'active',
        ]);

        $this->expectException(ValidationException::class);
        $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
    }

    /** Un montant déjà réglé à l'identique (double paiement) déclenche une alerte critique. */
    public function test_duplicate_payment_blocks_preparation(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(20_000_000);
        // Un premier décaissement de 8 M existe déjà (chemin legacy).
        $svc->execute($order->fresh(), ['amount' => 8_000_000], $this->manager->id);

        $this->expectException(ValidationException::class);
        $svc->prepare($order->fresh(), ['amount' => 8_000_000], $this->manager->id);
    }

    /** Un compte récemment modifié mais re-validé est signalé (élevé) sans bloquer. */
    public function test_recently_modified_account_is_high_not_blocking(): void
    {
        $svc = app(PaymentService::class);
        $changeSvc = app(BankAccountChangeService::class);
        $order = $this->issuedOrder(10_000_000);
        $account = ThirdPartyBankAccount::query()->whereHas('thirdParty', fn ($q) => $q->where('code', 'FOUR-002'))->firstOrFail();

        $change = $changeSvc->request($account, 'CM21 99999 00000 00000000000 99', 'Nouveau RIB fournisseur', $this->manager->id);
        $changeSvc->approve($change->fresh(), $this->accountant->id);
        // Après contrôle renforcé, le compte est re-validé.
        $account->fresh()->update(['status' => 'active', 'verified_at' => now(), 'verified_by' => $this->accountant->id]);

        $alerts = $svc->fraudReport($order->fresh(), 10_000_000, $account->fresh());
        $this->assertContains('account_recently_modified', array_column($alerts, 'code'));

        // Non bloquant : la préparation aboutit.
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $this->assertSame('draft', $payment->status);
    }

    /** SoD : l'approbateur d'une modification bancaire ne peut pas être le demandeur. */
    public function test_bank_change_requires_distinct_approver(): void
    {
        $changeSvc = app(BankAccountChangeService::class);
        $account = ThirdPartyBankAccount::query()->whereHas('thirdParty', fn ($q) => $q->where('code', 'FOUR-002'))->firstOrFail();
        $change = $changeSvc->request($account, 'CM21 88888 00000 00000000000 88', 'Changement de banque', $this->manager->id);

        $this->expectException(ValidationException::class);
        $changeSvc->approve($change->fresh(), $this->manager->id);
    }

    /** L'approbation applique la nouvelle coordonnée et remet le compte en vérification. */
    public function test_bank_change_applies_and_resets_verification(): void
    {
        $changeSvc = app(BankAccountChangeService::class);
        $account = ThirdPartyBankAccount::query()->whereHas('thirdParty', fn ($q) => $q->where('code', 'FOUR-002'))->firstOrFail();
        $change = $changeSvc->request($account, 'CM21 77777 00000 00000000000 77', 'Nouveau compte', $this->manager->id);

        $changeSvc->approve($change->fresh(), $this->accountant->id);

        $this->assertSame('approved', $change->fresh()->status);
        $fresh = $account->fresh();
        $this->assertSame('CM21 77777 00000 00000000000 77', $fresh->iban_or_account);
        $this->assertSame('pending', $fresh->status);
        $this->assertNull($fresh->verified_at);
    }
}
