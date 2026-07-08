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
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 1 « Ordonnancement » — Sécurité & fondations : partiels (cumul ≤ net liquidé), immuabilité, anti-IDOR.
 */
class PaymentOrderConformityTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private OrganizationUnit $org;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->exercise = Exercise::current();
        $this->org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
        $this->actingAs($this->manager);
    }

    private function validatedLiquidation(float $amount): Liquidation
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-O1-'.(++$this->seq),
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
            'reference' => 'CTR-O1-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-O'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Plusieurs ordonnancements partiels sont autorisés jusqu'au net liquidé, pas au-delà. */
    public function test_partial_orders_capped_at_liquidation_net(): void
    {
        $svc = app(PaymentOrderService::class);
        $liq = $this->validatedLiquidation(20_000_000); // net = 20 M

        $o1 = $svc->createFromLiquidation($liq->fresh(), $this->manager->id, 12_000_000);
        $this->assertSame('partial', $o1->order_type);
        $this->assertEqualsWithDelta(8_000_000, $svc->remainingToOrder($liq->fresh()), 0.01);

        $svc->createFromLiquidation($liq->fresh(), $this->manager->id, 8_000_000);
        $this->assertEqualsWithDelta(0, $svc->remainingToOrder($liq->fresh()), 0.01);

        $this->expectException(ValidationException::class);
        $svc->createFromLiquidation($liq->fresh(), $this->manager->id, 1_000_000);
    }

    /** Un ordonnancement couvrant la totalité est « unique » et reprend les rattachements. */
    public function test_full_order_is_unique_and_linked(): void
    {
        $liq = $this->validatedLiquidation(20_000_000);
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id);

        $this->assertSame('unique', $order->order_type);
        $this->assertEqualsWithDelta(20_000_000, (float) $order->ordered_amount, 0.01);
        $this->assertSame($liq->commitment_id, $order->commitment_id);
        $this->assertSame($liq->need_id, $order->need_id);
        $this->assertNotNull($order->beneficiary_name);
    }

    /** Un ordonnancement ne peut pas dépasser le net liquidé. */
    public function test_order_cannot_exceed_liquidation_net(): void
    {
        $liq = $this->validatedLiquidation(20_000_000);

        $this->expectException(ValidationException::class);
        app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id, 25_000_000);
    }

    /** Un ordonnancement émis (verrouillé) est immuable : ses montants de fond ne changent plus. */
    public function test_issued_order_is_immutable(): void
    {
        $liq = $this->validatedLiquidation(20_000_000);
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id);
        $order->update(['status' => 'issued']); // draft → issued (verrouillé)

        $this->expectException(\RuntimeException::class);
        $order->fresh()->update(['ordered_amount' => 1_000_000]);
    }

    /** Un ordonnancement émis ne peut pas être supprimé. */
    public function test_issued_order_cannot_be_deleted(): void
    {
        $liq = $this->validatedLiquidation(20_000_000);
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id);
        $order->update(['status' => 'issued']);

        $this->expectException(\RuntimeException::class);
        $order->fresh()->delete();
    }

    /** Anti-IDOR : un ordonnancement hors périmètre est invisible pour un utilisateur restreint. */
    public function test_scope_excludes_out_of_perimeter_orders(): void
    {
        $liq = $this->validatedLiquidation(20_000_000);
        app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id);

        $scope = app(OrganizationScopeService::class);
        $this->assertGreaterThanOrEqual(1, $scope->scopePaymentOrders(PaymentOrder::query(), $this->manager)->count());

        $restricted = User::query()->where('username', 'liquidateur')->firstOrFail();
        $restricted->assignments()->delete();
        $this->assertSame(0, $scope->scopePaymentOrders(PaymentOrder::query(), $restricted->fresh())->count());
    }
}
