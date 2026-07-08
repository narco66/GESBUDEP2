<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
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
use App\Services\Expenditure\TaxWithholdingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 5 « Liquidation » — Calculs serveur : référentiel de taux, retenues, pénalités, avances, net.
 */
class LiquidationCalculationTest extends TestCase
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

    private function approvedCommitment(float $amount): Commitment
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-L5-'.(++$this->seq),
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
            'reference' => 'CTR-L5-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        return $c->fresh();
    }

    private function liquidation(float $gross): Liquidation
    {
        return app(LiquidationService::class)->createFromCommitment(
            $this->approvedCommitment($gross)->fresh(),
            ['gross_amount' => $gross, 'reference' => 'LIQ-C'.(++$this->seq)],
        );
    }

    /** Le référentiel résout les taux par code ; un code inconnu donne 0. */
    public function test_referential_rate_resolution(): void
    {
        $rates = app(TaxWithholdingService::class);
        $this->assertEqualsWithDelta(18, $rates->rate('TVA'), 0.001);
        $this->assertEqualsWithDelta(5, $rates->rate('RG'), 0.001);
        $this->assertEqualsWithDelta(0, $rates->rate('INCONNU'), 0.001);
    }

    /** Le net est calculé serveur depuis le référentiel (TVA 18 %, RG 5 %, RF 5 %, RS 3,5 %). */
    public function test_calculation_from_referential(): void
    {
        $liq = $this->liquidation(100_000_000);
        $fresh = app(LiquidationCalculationService::class)->apply($liq, [], $this->manager->id);

        $this->assertEqualsWithDelta(18_000_000, (float) $fresh->taxes_amount, 0.01);
        $this->assertEqualsWithDelta(13_500_000, (float) $fresh->deductions_amount, 0.01); // 5% + 5% + 3,5%
        $this->assertEqualsWithDelta(68_500_000, (float) $fresh->net_amount, 0.01); // 100 − 18 − 13,5
    }

    /** Le montant net à payer ne peut pas être négatif. */
    public function test_net_cannot_be_negative(): void
    {
        $liq = $this->liquidation(100_000_000);

        $this->expectException(ValidationException::class);
        app(LiquidationCalculationService::class)->apply($liq, ['tva_rate' => 90, 'rg_rate' => 20], $this->manager->id);
    }

    /** Les pénalités sont plafonnées au plafond fourni. */
    public function test_penalty_is_capped(): void
    {
        $liq = $this->liquidation(100_000_000);
        $fresh = app(LiquidationCalculationService::class)->apply($liq, [
            'penalties_amount' => 20_000_000, 'penalty_cap' => 5_000_000,
        ], $this->manager->id);

        $this->assertEqualsWithDelta(5_000_000, (float) $fresh->penalties_amount, 0.01);
    }

    /** La récupération d'avance ne peut pas dépasser l'avance initiale de l'engagement. */
    public function test_advance_recovery_capped_by_engagement_advance(): void
    {
        $c = $this->approvedCommitment(100_000_000);
        $c->update(['advances_amount' => 5_000_000]); // avance initiale de l'engagement
        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => 100_000_000, 'reference' => 'LIQ-ADV']);

        $this->expectException(ValidationException::class);
        app(LiquidationCalculationService::class)->apply($liq, ['advance_recovery' => 6_000_000], $this->manager->id);
    }

    /** Après validation, le calcul est figé (immuabilité). */
    public function test_calculation_locked_after_validation(): void
    {
        $liq = $this->liquidation(100_000_000);
        $this->actingAs($this->controller);
        app(LiquidationService::class)->validate($liq->fresh());

        $this->expectException(ValidationException::class);
        app(LiquidationCalculationService::class)->apply($liq->fresh(), ['tva_rate' => 10], $this->manager->id);
    }
}
