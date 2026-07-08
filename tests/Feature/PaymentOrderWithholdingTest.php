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
use App\Services\Expenditure\LiquidationCalculationService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 3 « Ordonnancement » — Retenues/reversements repris de la liquidation & contrôle du bénéficiaire.
 */
class PaymentOrderWithholdingTest extends TestCase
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

    private function validatedLiquidation(float $gross, bool $withRetentions = false): Liquidation
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-O3-'.(++$this->seq),
            'organization_unit_id' => $this->org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin', 'need_type' => 'services', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => $gross, 'estimated_amount' => $gross]],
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
            'reference' => 'CTR-O3-'.$this->seq, 'title' => 'Contrat', 'amount' => $gross,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $gross, 'reference' => 'LIQ-O3'.$this->seq]);
        if ($withRetentions) {
            app(LiquidationCalculationService::class)->apply($liq->fresh(), [], $this->manager->id); // référentiel : TVA 18, RG 5, RF 5, RS 3,5
        }
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Les retenues de la liquidation sont reprises en lignes distinctes sur l'ordonnancement. */
    public function test_withholdings_generated_from_liquidation(): void
    {
        $liq = $this->validatedLiquidation(100_000_000, withRetentions: true);
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id);

        $w = $order->withholdings()->get();
        $this->assertCount(4, $w); // TVA + RG + RF + RS
        $this->assertEqualsWithDelta(18_000_000, (float) $w->firstWhere('code', 'TVA')->amount, 0.01);
        $this->assertEqualsWithDelta(5_000_000, (float) $w->firstWhere('code', 'RG')->amount, 0.01);
        $this->assertNotNull($w->firstWhere('code', 'RG')->account_code);
        $this->assertSame('pending', $w->firstWhere('code', 'RG')->reversal_status);
    }

    /** Les retenues d'un ordonnancement partiel sont calculées au prorata de la tranche. */
    public function test_partial_order_withholdings_prorated(): void
    {
        $liq = $this->validatedLiquidation(100_000_000, withRetentions: true); // net = 68,5 M
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id, 34_250_000); // moitié

        $tva = $order->withholdings()->where('code', 'TVA')->first();
        $this->assertEqualsWithDelta(9_000_000, (float) $tva->amount, 0.01); // 18 M × 0,5
    }

    /** L'approbation est bloquée si le bénéficiaire n'a pas de compte bancaire au référentiel. */
    public function test_beneficiary_without_bank_account_blocks_approval(): void
    {
        $liq = $this->validatedLiquidation(20_000_000);
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id);

        ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail()->bankAccounts()->delete();

        $this->expectException(ValidationException::class);
        app(PaymentOrderService::class)->approve($order->fresh(), $this->ordonnateur->id);
    }

    /** L'approbation est bloquée si le bénéficiaire est inactif/bloqué. */
    public function test_blocked_beneficiary_blocks_approval(): void
    {
        $liq = $this->validatedLiquidation(20_000_000);
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id);

        ThirdParty::query()->where('code', 'FOUR-002')->update(['status' => 'blocked']);

        $this->expectException(ValidationException::class);
        app(PaymentOrderService::class)->approve($order->fresh(), $this->ordonnateur->id);
    }
}
