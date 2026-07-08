<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\PayerAccount;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use App\Services\Expenditure\TreasuryService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 4 « Paiement » — Trésorerie : comptes payeurs, disponibilité et programmation.
 */
class PaymentTreasuryTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private User $ordonnateur;

    private User $accountant;

    private OrganizationUnit $org;

    private Exercise $exercise;

    private PayerAccount $account;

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
        $this->account = PayerAccount::query()->where('is_default', true)->firstOrFail();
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
            'reference' => 'EB-P4-'.(++$this->seq),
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
            'reference' => 'CTR-P4-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-P4'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** La programmation affecte un compte payeur, planifie et passe le paiement « programmé ». */
    public function test_program_sets_account_and_schedules(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $svc->program($payment->fresh(), ['payer_account_id' => $this->account->id, 'priority' => 'high'], $this->manager->id);

        $fresh = $payment->fresh();
        $this->assertSame('scheduled', $fresh->status);
        $this->assertSame($this->account->id, $fresh->payer_account_id);
        $this->assertSame('high', $fresh->priority);
    }

    /** Une trésorerie insuffisante met le paiement « en attente de trésorerie ». */
    public function test_insufficient_treasury_awaits(): void
    {
        $svc = app(PaymentService::class);
        $poor = PayerAccount::query()->create([
            'reference' => 'CPT-TEST-POOR', 'label' => 'Compte peu approvisionné', 'account_type' => 'bank',
            'currency_id' => $this->account->currency_id, 'book_balance' => 5_000_000,
            'available_balance' => 5_000_000, 'status' => 'active',
        ]);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $svc->program($payment->fresh(), ['payer_account_id' => $poor->id], $this->manager->id);
        $this->assertSame('awaiting_treasury', $payment->fresh()->status);
    }

    /** Le plafond par décaissement du compte payeur bloque la programmation. */
    public function test_ceiling_blocks_program(): void
    {
        $svc = app(PaymentService::class);
        $capped = PayerAccount::query()->create([
            'reference' => 'CPT-TEST-CAP', 'label' => 'Compte plafonné', 'account_type' => 'bank',
            'currency_id' => $this->account->currency_id, 'book_balance' => 1_000_000_000,
            'available_balance' => 1_000_000_000, 'ceiling_per_payment' => 5_000_000, 'status' => 'active',
        ]);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $this->expectException(ValidationException::class);
        $svc->program($payment->fresh(), ['payer_account_id' => $capped->id], $this->manager->id);
    }

    /** Une devise de compte incompatible bloque la programmation. */
    public function test_currency_mismatch_blocks_program(): void
    {
        $svc = app(PaymentService::class);
        $foreignCurrency = Currency::query()->where('code', '!=', 'XAF')->first();
        if (! $foreignCurrency) {
            $this->markTestSkipped('Aucune devise étrangère au référentiel.');
        }
        $eurAccount = PayerAccount::query()->create([
            'reference' => 'CPT-TEST-EUR', 'label' => 'Compte devise', 'account_type' => 'bank',
            'currency_id' => $foreignCurrency->id, 'book_balance' => 1_000_000_000,
            'available_balance' => 1_000_000_000, 'status' => 'active',
        ]);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $this->expectException(ValidationException::class);
        $svc->program($payment->fresh(), ['payer_account_id' => $eurAccount->id], $this->manager->id);
    }

    /** À l'exécution, le compte payeur programmé est débité (solde comptable et disponible). */
    public function test_confirm_execution_debits_payer_account(): void
    {
        $svc = app(PaymentService::class);
        $before = (float) $this->account->available_balance;
        $order = $this->issuedOrder(10_000_000);

        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $svc->program($payment->fresh(), ['payer_account_id' => $this->account->id], $this->manager->id);
        $svc->submit($payment->fresh(), $this->manager->id);
        $svc->validate($payment->fresh(), $this->accountant->id);
        $svc->sign($payment->fresh(), $this->accountant->id);
        $svc->transmit($payment->fresh(), $this->accountant->id);
        $svc->confirmExecution($payment->fresh(), ['bank_reference' => 'BK-9'], $this->accountant->id);

        $this->assertSame('executed', $payment->fresh()->status);
        $this->assertEqualsWithDelta($before - 10_000_000, (float) $this->account->fresh()->available_balance, 0.01);
    }

    /** La trésorerie mobilisable déduit les décaissements déjà engagés (programmés non exécutés). */
    public function test_available_balance_deducts_engaged(): void
    {
        $svc = app(PaymentService::class);
        $treasury = app(TreasuryService::class);
        $before = $treasury->availableBalance($this->account);

        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $svc->program($payment->fresh(), ['payer_account_id' => $this->account->id], $this->manager->id);

        $this->assertEqualsWithDelta($before - 10_000_000, $treasury->availableBalance($this->account->fresh()), 0.01);
    }
}
