<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 4 « Ordonnancement » — Partiels / définitifs / rectificatifs / réémission.
 */
class PaymentOrderPartialRectifyTest extends TestCase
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

    private function validatedLiquidation(float $amount): Liquidation
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-O4-'.(++$this->seq),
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
            'reference' => 'CTR-O4-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-O4'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Les ordonnancements partiels mettent à jour le statut de la liquidation ; le solde nul la clôt. */
    public function test_partial_orders_update_liquidation_status(): void
    {
        $svc = app(PaymentOrderService::class);
        $liq = $this->validatedLiquidation(20_000_000);

        $o1 = $svc->createFromLiquidation($liq->fresh(), $this->manager->id, 12_000_000);
        $svc->emit($o1->fresh(), $this->ordonnateur->id);
        $this->assertSame('partially_ordered', $liq->fresh()->status);
        $this->assertEqualsWithDelta(8_000_000, $svc->remainingToOrder($liq->fresh()), 0.01);

        $o2 = $svc->createFromLiquidation($liq->fresh(), $this->manager->id, 8_000_000);
        $svc->emit($o2->fresh(), $this->ordonnateur->id);
        $this->assertSame('fully_ordered', $liq->fresh()->status);
    }

    /** La rectification crée une nouvelle version rattachée, l'original devenant immuable. */
    public function test_rectify_creates_versioned_replacement(): void
    {
        $svc = app(PaymentOrderService::class);
        $liq = $this->validatedLiquidation(20_000_000);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id);
        $svc->emit($order->fresh(), $this->ordonnateur->id);

        $new = $svc->rectify($order->fresh(), ['reason' => 'Montant erroné', 'ordered_amount' => 15_000_000], $this->manager->id);

        $this->assertSame('rectified', $order->fresh()->status);
        $this->assertSame('rectificative', $new->order_type);
        $this->assertSame(2, (int) $new->version);
        $this->assertSame($order->id, $new->parent_payment_order_id);
        $this->assertEqualsWithDelta(15_000_000, (float) $new->ordered_amount, 0.01);
        $this->assertEqualsWithDelta(5_000_000, $svc->remainingToOrder($liq->fresh()), 0.01);
    }

    /** Un ordonnancement rectifié (émis) est immuable. */
    public function test_rectified_original_is_immutable(): void
    {
        $svc = app(PaymentOrderService::class);
        $liq = $this->validatedLiquidation(20_000_000);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id);
        $svc->emit($order->fresh(), $this->ordonnateur->id);
        $svc->rectify($order->fresh(), ['reason' => 'x', 'ordered_amount' => 10_000_000], $this->manager->id);

        $this->expectException(\RuntimeException::class);
        $order->fresh()->update(['ordered_amount' => 1_000_000]);
    }

    /** Un ordonnancement rejeté peut être réémis (nouvelle version, anti double paiement). */
    public function test_reissue_from_rejected(): void
    {
        $svc = app(PaymentOrderService::class);
        $liq = $this->validatedLiquidation(20_000_000);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id);
        $svc->reject($order->fresh(), 'Bénéficiaire erroné', $this->ordonnateur->id);

        $new = $svc->reissue($order->fresh(), 'Correction du bénéficiaire', $this->manager->id);

        $this->assertSame('reissued', $order->fresh()->status);
        $this->assertSame('reissue', $new->order_type);
        $this->assertSame($order->id, $new->parent_payment_order_id);
        // L'original réémis est exclu du cumul → pas de double paiement.
        $this->assertEqualsWithDelta(0, $svc->remainingToOrder($liq->fresh()), 0.01); // 20 − 20 (nouveau)
    }

    /** Marquer définitif clôt le cycle d'ordonnancement de la liquidation. */
    public function test_mark_definitive_closes_cycle(): void
    {
        $svc = app(PaymentOrderService::class);
        $liq = $this->validatedLiquidation(20_000_000);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id, 12_000_000);
        $svc->emit($order->fresh(), $this->ordonnateur->id);
        $this->assertSame('partially_ordered', $liq->fresh()->status);

        $svc->markDefinitive($order->fresh(), $this->ordonnateur->id);
        $this->assertSame('definitive', $order->fresh()->order_type);
        $this->assertSame('fully_ordered', $liq->fresh()->status);
    }

    /** Seul un ordonnancement approuvé/émis peut être rectifié. */
    public function test_rectify_requires_issued(): void
    {
        $svc = app(PaymentOrderService::class);
        $liq = $this->validatedLiquidation(20_000_000);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id); // draft

        $this->expectException(ValidationException::class);
        $svc->rectify($order->fresh(), ['reason' => 'x', 'ordered_amount' => 10_000_000], $this->manager->id);
    }
}
