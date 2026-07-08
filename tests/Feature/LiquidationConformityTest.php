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
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 1 « Liquidation » — Sécurité & fondations : plafond = net engagé, immuabilité, anti-IDOR.
 */
class LiquidationConformityTest extends TestCase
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
            'reference' => 'EB-L1-'.(++$this->seq),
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
            'reference' => 'CTR-L1-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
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

    /** FIX critique : le plafond liquidable suit le NET engagé (total − dégagements), pas le total. */
    public function test_liquidation_ceiling_follows_net_engaged_after_reduction(): void
    {
        $c = $this->approvedCommitment(20_000_000);
        app(CommitmentService::class)->reduce($c->fresh(), 12_000_000, $this->controller->id, 'Dégagement du solde');

        // 15 M ≤ total (20 M) mais > net engagé (12 M) → doit être refusé.
        $this->expectException(ValidationException::class);
        app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => 15_000_000, 'reference' => 'LIQ-CEIL']);
    }

    /** Un engagement réduit reste liquidable jusqu'à son net engagé. */
    public function test_reduced_commitment_is_liquidable_up_to_net(): void
    {
        $c = $this->approvedCommitment(20_000_000);
        app(CommitmentService::class)->reduce($c->fresh(), 12_000_000, $this->controller->id, 'Dégagement du solde');

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => 12_000_000, 'reference' => 'LIQ-OK']);
        $this->assertEqualsWithDelta(12_000_000, (float) $liq->net_amount, 0.01);
        $this->assertSame($c->need_id, $liq->need_id);
        $this->assertSame($this->manager->id, $liq->manager_id);
    }

    /** Une liquidation validée est immuable : ses montants de fond ne peuvent plus changer. */
    public function test_validated_liquidation_is_immutable(): void
    {
        $c = $this->approvedCommitment(20_000_000);
        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => 20_000_000, 'reference' => 'LIQ-IMM']);
        $liq = $this->validateAsController($liq);

        $this->expectException(\RuntimeException::class);
        $liq->fresh()->update(['gross_amount' => 5_000_000]);
    }

    /** Une liquidation validée ne peut pas être supprimée. */
    public function test_validated_liquidation_cannot_be_deleted(): void
    {
        $c = $this->approvedCommitment(20_000_000);
        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => 20_000_000, 'reference' => 'LIQ-DEL']);
        $liq = $this->validateAsController($liq);

        $this->expectException(\RuntimeException::class);
        $liq->fresh()->delete();
    }

    /** Anti-IDOR : une liquidation hors périmètre est invisible pour un utilisateur restreint. */
    public function test_scope_excludes_out_of_perimeter_liquidations(): void
    {
        $c = $this->approvedCommitment(20_000_000);
        app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => 20_000_000, 'reference' => 'LIQ-SCOPE']);

        $scope = app(OrganizationScopeService::class);

        // nodoua (administrateur) = rôle global → voit tout.
        $this->assertGreaterThanOrEqual(1, $scope->scopeLiquidations(Liquidation::query(), $this->manager)->count());

        // Utilisateur non global sans affectation → périmètre vide → aucune liquidation.
        $restricted = User::query()->where('username', 'liquidateur')->firstOrFail();
        $restricted->assignments()->delete();
        $this->assertSame(0, $scope->scopeLiquidations(Liquidation::query(), $restricted->fresh())->count());
    }
}
