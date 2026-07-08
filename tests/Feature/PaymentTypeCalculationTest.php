<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderWithholding;
use App\Models\PaymentWithholding;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentCalculationService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 5 « Paiement » — Types & modes + calculs serveur (retenues/reversements séparés) + partiels.
 */
class PaymentTypeCalculationTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private User $ordonnateur;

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
        $this->exercise = Exercise::current();
        $this->org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
        $this->actingAs($this->manager);
    }

    /** Ordonnancement émis avec une retenue TVA portée manuellement (pour tester le prorata). */
    private function issuedOrderWithTva(float $net, float $tva): PaymentOrder
    {
        $order = $this->issuedOrder($net);
        PaymentOrderWithholding::query()->create([
            'payment_order_id' => $order->id,
            'code' => 'TVA', 'label' => 'Taxe sur la valeur ajoutée',
            'base' => $net, 'rate' => 18, 'amount' => $tva,
            'reversal_beneficiary' => 'Administration fiscale', 'account_code' => '4434',
            'reversal_status' => 'pending',
        ]);

        return $order->fresh();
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
            'reference' => 'EB-P5-'.(++$this->seq),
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
            'reference' => 'CTR-P5-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-P5'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Les retenues sont reprises au prorata sur des lignes distinctes du paiement, liées et « pending ». */
    public function test_withholdings_prorated_and_tracked(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrderWithTva(20_000_000, 3_600_000);

        // Paiement partiel de 10 M (moitié) → retenue TVA prorata = 1,8 M.
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $line = PaymentWithholding::query()->where('payment_id', $payment->id)->where('code', 'TVA')->firstOrFail();
        $this->assertEqualsWithDelta(1_800_000, (float) $line->amount, 0.01);
        $this->assertSame('pending', $line->reversal_status);
        $this->assertSame('Administration fiscale', $line->reversal_beneficiary);
        $this->assertEqualsWithDelta(1_800_000, (float) $payment->fresh()->withholdings_amount, 0.01);
        $this->assertEqualsWithDelta(11_800_000, (float) $payment->fresh()->gross_amount, 0.01);
    }

    /** Le montant en toutes lettres et la contre-valeur sont calculés côté serveur. */
    public function test_amount_in_words_and_counter_value(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $breakdown = app(PaymentCalculationService::class)->breakdown($order->fresh(), 10_000_000);
        $this->assertNotEmpty($breakdown['in_words']);
        $this->assertEqualsWithDelta(10_000_000, $breakdown['counter_value'], 0.01);
        $this->assertEqualsWithDelta(10_000_000, (float) $payment->fresh()->counter_value_amount, 0.01);
    }

    /** Un type de paiement non autorisé est refusé. */
    public function test_invalid_payment_type_is_rejected(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);

        $this->expectException(ValidationException::class);
        $svc->prepare($order->fresh(), ['amount' => 10_000_000, 'payment_type' => 'bogus'], $this->manager->id);
    }

    /** Un mode de règlement non autorisé est refusé. */
    public function test_invalid_payment_method_is_rejected(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);

        $this->expectException(ValidationException::class);
        $svc->prepare($order->fresh(), ['amount' => 10_000_000, 'payment_method' => 'bitcoin'], $this->manager->id);
    }

    /** Un paiement partiel est typé « partial » et le mode « cash » est accepté. */
    public function test_partial_type_and_cash_method(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(20_000_000);

        $payment = $svc->prepare($order->fresh(), ['amount' => 8_000_000, 'payment_method' => 'cash'], $this->manager->id);
        $this->assertSame('partial', $payment->payment_type);
        $this->assertSame('cash', $payment->payment_method);
    }
}
