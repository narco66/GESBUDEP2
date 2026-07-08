<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 1 « Paiement » — Sécurité & fondations : reste-à-payer (cumul ≤ ordonnancé net), immuabilité, anti-IDOR.
 */
class PaymentConformityTest extends TestCase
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
            'reference' => 'EB-P1-'.(++$this->seq),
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
            'reference' => 'CTR-P1-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-P1'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Les paiements partiels s'accumulent sans dépasser le net ordonnancé ; le solde clôt l'ordonnancement. */
    public function test_partial_payments_capped_and_close_order(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(20_000_000);

        $p1 = $svc->execute($order->fresh(), ['amount' => 12_000_000], $this->manager->id);
        $this->assertSame('partial', $p1->payment_type);
        $this->assertEqualsWithDelta(8_000_000, $svc->remainingToPay($order->fresh()), 0.01);

        $svc->execute($order->fresh(), ['amount' => 8_000_000], $this->manager->id);
        $this->assertEqualsWithDelta(0, $svc->remainingToPay($order->fresh()), 0.01);
        $this->assertSame('paid', $order->fresh()->status);
    }

    /** Un paiement supérieur au reste à payer est refusé. */
    public function test_payment_exceeding_remaining_is_refused(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);

        $this->expectException(ValidationException::class);
        $svc->execute($order->fresh(), ['amount' => 12_000_000], $this->manager->id);
    }

    /** Un ordonnancement totalement payé n'est plus payable. */
    public function test_fully_paid_order_is_no_longer_payable(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $svc->execute($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $this->assertFalse($svc->isPayable($order->fresh()));
        $this->expectException(ValidationException::class);
        $svc->execute($order->fresh(), ['amount' => 1_000_000], $this->manager->id);
    }

    /** Un paiement exécuté est immuable (montant figé). */
    public function test_executed_payment_is_immutable(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->execute($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $this->expectException(\RuntimeException::class);
        $payment->fresh()->update(['amount' => 1]);
    }

    /** Un paiement exécuté ne peut pas être supprimé. */
    public function test_executed_payment_cannot_be_deleted(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->execute($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $this->expectException(\RuntimeException::class);
        $payment->fresh()->delete();
    }

    /** Anti-IDOR : un paiement hors périmètre est invisible pour un utilisateur restreint. */
    public function test_scope_excludes_out_of_perimeter_payments(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $svc->execute($order->fresh(), ['amount' => 5_000_000], $this->manager->id);

        $scope = app(OrganizationScopeService::class);
        $this->assertGreaterThanOrEqual(1, $scope->scopePayments(Payment::query(), $this->manager)->count());

        $restricted = User::query()->where('username', 'liquidateur')->firstOrFail();
        $restricted->assignments()->delete();
        $this->assertSame(0, $scope->scopePayments(Payment::query(), $restricted->fresh())->count());
    }
}
