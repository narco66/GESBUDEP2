<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Budget\BudgetLedgerService;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 5 « Engagement » — Engagements partiels/complémentaires & réductions/dégagements.
 */
class CommitmentPartialReductionTest extends TestCase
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

    private function budgetLine(): BudgetLine
    {
        return BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
    }

    private function supplier(): string
    {
        return ThirdParty::query()->where('code', 'FOUR-002')->value('id');
    }

    private function approvedNeed(float $amount): Need
    {
        $line = $this->budgetLine();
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

        return $need->fresh();
    }

    private function prepareAndApprove(Commitment $c): Commitment
    {
        $s = app(CommitmentService::class);
        $s->reserveAll($c->fresh(), $this->manager->id);
        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $c->third_party_id,
            'reference' => 'CTR-P5-'.(++$this->seq), 'title' => 'Contrat', 'amount' => $c->total_amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $s->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $s->recordAccounting($c->fresh(), $this->manager->id);

        return $s->approve($c->fresh(), $this->controller->id);
    }

    /** Plusieurs engagements partiels sur un besoin, plafonnés à son montant validé. */
    public function test_partial_engagements_cap_at_need_amount(): void
    {
        $need = $this->approvedNeed(30_000_000);
        $s = app(CommitmentService::class);

        $c1 = $s->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id, 10_000_000);
        $this->assertSame('partial', $c1->engagement_kind);
        $this->assertEqualsWithDelta(10_000_000, (float) $c1->total_amount, 0.01);

        $c2 = $s->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id, 20_000_000);
        $this->assertEqualsWithDelta(20_000_000, (float) $c2->total_amount, 0.01);

        // Cumul = 30 M = montant du besoin → un engagement supplémentaire est refusé.
        $this->expectException(ValidationException::class);
        $s->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id, 1_000_000);
    }

    /** Un engagement dépassant le solde restant est refusé. */
    public function test_partial_over_remaining_rejected(): void
    {
        $need = $this->approvedNeed(10_000_000);

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id, 12_000_000);
    }

    /** Un engagement couvrant la totalité reste « initial » et reprend les lignes du besoin. */
    public function test_full_engagement_is_initial(): void
    {
        $need = $this->approvedNeed(15_000_000);
        $c = app(CommitmentService::class)->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id);

        $this->assertSame('initial', $c->engagement_kind);
        $this->assertNotNull($c->lines->first()->need_line_id);
    }

    /** L'engagement complémentaire est rattaché à l'engagement initial et porte le solde restant. */
    public function test_complement_links_to_parent(): void
    {
        $need = $this->approvedNeed(20_000_000);
        $s = app(CommitmentService::class);

        $c1 = $s->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id, 8_000_000);
        $comp = $s->createComplement($c1->fresh(), $this->manager->id);

        $this->assertSame('complement', $comp->engagement_kind);
        $this->assertSame($c1->id, $comp->parent_commitment_id);
        $this->assertEqualsWithDelta(12_000_000, (float) $comp->total_amount, 0.01);
    }

    /** Le besoin n'est « transformé » que lorsqu'il est entièrement engagé. */
    public function test_need_transformed_only_when_fully_engaged(): void
    {
        $need = $this->approvedNeed(20_000_000);
        $s = app(CommitmentService::class);

        $a = $s->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id, 8_000_000);
        $this->prepareAndApprove($a);
        $this->assertSame('approved', $need->fresh()->status); // solde de 12 M encore engageable

        $b = $s->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id, 12_000_000);
        $this->prepareAndApprove($b);
        $this->assertSame('transformed', $need->fresh()->status);
    }

    /** La réduction dégage le crédit (l'engagé de la ligne diminue) et trace le montant réduit. */
    public function test_reduce_releases_credit(): void
    {
        $need = $this->approvedNeed(20_000_000);
        $c = app(CommitmentService::class)->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id);
        $this->prepareAndApprove($c);

        $ledger = app(BudgetLedgerService::class);
        $engagedBefore = (float) $ledger->lineBalances($need->budgetLine)['engaged'];

        app(CommitmentService::class)->reduce($c->fresh(), 12_000_000, $this->controller->id, 'Marché revu à la baisse');

        $fresh = $c->fresh();
        $this->assertSame('reduced', $fresh->status);
        $this->assertEqualsWithDelta(8_000_000, (float) $fresh->reduced_amount, 0.01);
        $this->assertEqualsWithDelta(12_000_000, $fresh->netEngagedAmount(), 0.01);

        $engagedAfter = (float) $ledger->lineBalances($need->budgetLine->fresh())['engaged'];
        $this->assertEqualsWithDelta($engagedBefore - 8_000_000, $engagedAfter, 0.01);
    }

    /** On ne peut pas réduire un engagement sous le montant déjà liquidé. */
    public function test_reduce_cannot_go_below_liquidated(): void
    {
        $need = $this->approvedNeed(20_000_000);
        $c = app(CommitmentService::class)->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id);
        $this->prepareAndApprove($c);

        Liquidation::query()->create([
            'exercise_id' => $this->exercise->id, 'commitment_id' => $c->id,
            'reference' => 'LIQ-P5-'.$this->seq, 'gross_amount' => 15_000_000, 'net_amount' => 15_000_000,
            'currency_id' => $c->currency_id, 'status' => 'approved', 'created_by' => $this->manager->id,
        ]);

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->reduce($c->fresh(), 10_000_000, $this->controller->id, 'Tentative sous le liquidé');
    }
}
