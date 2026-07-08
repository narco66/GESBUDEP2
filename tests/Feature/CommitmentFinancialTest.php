<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 4 « Engagement » — Calculs financiers (HT/TVA/TTC/net) & réservation enrichie (expiration).
 */
class CommitmentFinancialTest extends TestCase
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

    private function draftCommitment(float $amount = 20_000_000): Commitment
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-FIN-'.(++$this->seq),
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

        return app(CommitmentService::class)->createFromNeed($need->fresh(), $tp->id, $this->manager->id);
    }

    private function prepared(): Commitment
    {
        $service = app(CommitmentService::class);
        $c = $this->draftCommitment();
        $service->reserveAll($c->fresh(), $this->manager->id);

        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $c->third_party_id,
            'reference' => 'CTR-FIN-'.$this->seq, 'title' => 'Contrat', 'amount' => $c->total_amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $service->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $service->recordAccounting($c->fresh(), $this->manager->id);

        return $c->fresh();
    }

    /** La décomposition HT/TVA/TTC/net est calculée côté serveur. */
    public function test_financials_computed_server_side(): void
    {
        $c = $this->draftCommitment(20_000_000);
        app(CommitmentService::class)->updateFinancials($c, [
            'tva_rate' => 18,
            'deductions_amount' => 1_000_000,
        ], $this->manager->id);

        $fresh = $c->fresh();
        $this->assertEqualsWithDelta(20_000_000, (float) $fresh->amount_ht, 0.01);
        $this->assertEqualsWithDelta(3_600_000, (float) $fresh->taxes_amount, 0.01);
        $this->assertEqualsWithDelta(23_600_000, (float) $fresh->amount_ttc, 0.01);
        $this->assertEqualsWithDelta(22_600_000, (float) $fresh->net_amount, 0.01); // TTC − retenues
    }

    /** Les retenues/remises/pénalités ne peuvent pas dépasser le TTC. */
    public function test_reductions_cannot_exceed_ttc(): void
    {
        $c = $this->draftCommitment(10_000_000);

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->updateFinancials($c, ['tva_rate' => 0, 'deductions_amount' => 11_000_000], $this->manager->id);
    }

    /** La réservation reçoit une date d'expiration à sa création. */
    public function test_reservation_has_expiry(): void
    {
        $service = app(CommitmentService::class);
        $c = $this->draftCommitment();
        $service->reserveAll($c->fresh(), $this->manager->id);

        $reservation = $c->fresh()->lines->first()->creditReservation;
        $this->assertNotNull($reservation->expires_at);
        $this->assertTrue($reservation->expires_at->isFuture());
    }

    /** Une réservation expirée ne peut pas être consommée par le visa. */
    public function test_expired_reservation_blocks_visa(): void
    {
        $c = $this->prepared();
        $c->lines->first()->creditReservation->update(['expires_at' => now()->subDay()->toDateString()]);

        $this->actingAs($this->controller);
        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->approve($c->fresh(), $this->controller->id);
    }
}
