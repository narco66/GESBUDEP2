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
use App\Services\Expenditure\LiquidationReconciliationService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 6 « Liquidation » — Partielles / définitives / rectificatives + rapprochement.
 */
class LiquidationPartialRectifyTest extends TestCase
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
            'reference' => 'EB-L6-'.(++$this->seq),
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
            'reference' => 'CTR-L6-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        return $c->fresh();
    }

    private function validateAsController(Liquidation $liq): Liquidation
    {
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Les liquidations partielles mettent à jour le solde ; le solde nul clôt l'engagement. */
    public function test_partial_liquidations_update_remaining_and_close(): void
    {
        $svc = app(LiquidationService::class);
        $c = $this->approvedCommitment(100_000_000);

        $l1 = $svc->createFromCommitment($c, ['gross_amount' => 60_000_000, 'reference' => 'LIQ-P1']);
        $this->assertSame('partial', $l1->liquidation_type);
        $this->validateAsController($l1);
        $this->assertEqualsWithDelta(40_000_000, $svc->remainingToLiquidate($c->fresh()), 0.01);
        $this->assertSame('approved', $c->fresh()->status);

        $l2 = $svc->createFromCommitment($c->fresh(), ['gross_amount' => 40_000_000, 'reference' => 'LIQ-P2']);
        $this->validateAsController($l2);
        $this->assertEqualsWithDelta(0, $svc->remainingToLiquidate($c->fresh()), 0.01);
        $this->assertSame('fully_liquidated', $c->fresh()->status);
    }

    /** Une liquidation couvrant la totalité est « unique » et clôt l'engagement au visa. */
    public function test_full_liquidation_is_unique_and_blocks_further(): void
    {
        $svc = app(LiquidationService::class);
        $c = $this->approvedCommitment(100_000_000);

        $l = $svc->createFromCommitment($c, ['gross_amount' => 100_000_000, 'reference' => 'LIQ-U']);
        $this->assertSame('unique', $l->liquidation_type);
        $this->validateAsController($l);
        $this->assertSame('fully_liquidated', $c->fresh()->status);

        $this->expectException(ValidationException::class);
        $svc->createFromCommitment($c->fresh(), ['gross_amount' => 1_000_000, 'reference' => 'LIQ-X']);
    }

    /** La rectification crée une nouvelle version rattachée, l'originale devenant immuable. */
    public function test_rectify_creates_versioned_replacement(): void
    {
        $svc = app(LiquidationService::class);
        $c = $this->approvedCommitment(100_000_000);
        $l = $svc->createFromCommitment($c, ['gross_amount' => 100_000_000, 'reference' => 'LIQ-R']);
        $this->validateAsController($l);

        $new = $svc->rectify($l->fresh(), ['reason' => 'Montant erroné', 'gross_amount' => 80_000_000], $this->manager->id);

        $this->assertSame('rectified', $l->fresh()->status);
        $this->assertSame('rectificative', $new->liquidation_type);
        $this->assertSame(2, (int) $new->version);
        $this->assertSame($l->id, $new->parent_liquidation_id);
        $this->assertEqualsWithDelta(80_000_000, (float) $new->net_amount, 0.01);
        // L'originale (rectifiée) est exclue du cumul : reste = 100 − 80.
        $this->assertEqualsWithDelta(20_000_000, $svc->remainingToLiquidate($c->fresh()), 0.01);
    }

    /** Une liquidation rectifiée (validée) est immuable. */
    public function test_rectified_original_is_immutable(): void
    {
        $svc = app(LiquidationService::class);
        $c = $this->approvedCommitment(100_000_000);
        $l = $svc->createFromCommitment($c, ['gross_amount' => 100_000_000, 'reference' => 'LIQ-IM']);
        $this->validateAsController($l);
        $svc->rectify($l->fresh(), ['reason' => 'x', 'gross_amount' => 50_000_000], $this->manager->id);

        $this->expectException(\RuntimeException::class);
        $l->fresh()->update(['gross_amount' => 1_000_000]);
    }

    /** Seule une liquidation validée peut être rectifiée. */
    public function test_rectify_requires_validated(): void
    {
        $svc = app(LiquidationService::class);
        $c = $this->approvedCommitment(100_000_000);
        $l = $svc->createFromCommitment($c, ['gross_amount' => 100_000_000, 'reference' => 'LIQ-NV']);

        $this->expectException(ValidationException::class);
        $svc->rectify($l->fresh(), ['reason' => 'x', 'gross_amount' => 50_000_000], $this->manager->id);
    }

    /** Marquer définitive clôt le cycle de liquidation de l'engagement. */
    public function test_mark_definitive_closes_cycle(): void
    {
        $svc = app(LiquidationService::class);
        $c = $this->approvedCommitment(100_000_000);
        $l = $svc->createFromCommitment($c, ['gross_amount' => 60_000_000, 'reference' => 'LIQ-DF']);
        $this->validateAsController($l);
        $this->assertSame('approved', $c->fresh()->status); // reste 40 M

        $svc->markDefinitive($l->fresh(), $this->controller->id);
        $this->assertSame('definitive', $l->fresh()->liquidation_type);
        $this->assertSame('fully_liquidated', $c->fresh()->status);
    }

    /** Le rapprochement expose les montants et écarts de la chaîne. */
    public function test_reconciliation_reports_amounts(): void
    {
        $svc = app(LiquidationService::class);
        $c = $this->approvedCommitment(100_000_000);
        $l = $svc->createFromCommitment($c, ['gross_amount' => 100_000_000, 'reference' => 'LIQ-RC']);

        $rec = app(LiquidationReconciliationService::class)->reconcile($l->fresh(), $svc);
        $this->assertEqualsWithDelta(100_000_000, $rec['engaged'], 0.01);
        $this->assertEqualsWithDelta(100_000_000, $rec['remaining'] + $rec['liquidated_cumul'], 0.01);
    }
}
