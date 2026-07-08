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
 * Lot 3 « Engagement » — Composante administrative & contrôle budgétaire distinct du visa.
 */
class CommitmentAdministrativeTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;       // gestionnaire / créateur

    private User $controller;    // responsable budgétaire (contrôle budgétaire)

    private User $financialVisa; // contrôleur financier (visa) — distinct du contrôle budgétaire

    private OrganizationUnit $org;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->financialVisa = User::query()->where('username', 'admin.fonctionnel')->firstOrFail();
        $this->exercise = Exercise::current();
        $this->org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
        $this->actingAs($this->manager);
    }

    private function draftCommitment(): Commitment
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-ADM-'.(++$this->seq),
            'organization_unit_id' => $this->org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin', 'need_type' => 'services', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => 20_000_000, 'estimated_amount' => 20_000_000]],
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
            'reference' => 'CTR-ADM-'.$this->seq, 'title' => 'Contrat', 'amount' => $c->total_amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $service->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $service->recordAccounting($c->fresh(), $this->manager->id);

        return $c->fresh();
    }

    /** L'engagement administratif enregistre la décision interne (mode d'acquisition, autorité). */
    public function test_record_administrative_stamps_decision(): void
    {
        $c = $this->draftCommitment();
        app(CommitmentService::class)->recordAdministrative($c, [
            'acquisition_mode' => 'appel_offres',
            'authority_id' => $this->financialVisa->id,
            'description' => 'Dépense opportune et régulière.',
        ], $this->manager->id);

        $fresh = $c->fresh();
        $this->assertSame('appel_offres', $fresh->acquisition_mode);
        $this->assertSame($this->financialVisa->id, $fresh->authority_id);
        $this->assertNotNull($fresh->administrative_at);
    }

    /** Le contrôle budgétaire ne s'exerce que sur un dossier soumis. */
    public function test_budget_control_requires_submitted(): void
    {
        $c = $this->prepared(); // in_control, pas encore soumis

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->budgetControl($c, $this->controller->id);
    }

    /** Le contrôle budgétaire (acteur ≠ créateur) trace le responsable et passe au statut dédié. */
    public function test_budget_control_by_distinct_actor(): void
    {
        $service = app(CommitmentService::class);
        $c = $this->prepared();
        $service->submit($c->fresh(), $this->manager->id);

        $this->actingAs($this->controller);
        $service->budgetControl($c->fresh(), $this->controller->id);

        $fresh = $c->fresh();
        $this->assertSame('budget_control', $fresh->status);
        $this->assertSame($this->controller->id, $fresh->budget_controlled_by);
    }

    /** SoD : le créateur ne peut pas assurer le contrôle budgétaire de son propre engagement. */
    public function test_creator_cannot_budget_control_own(): void
    {
        $service = app(CommitmentService::class);
        $c = $this->prepared();
        $service->submit($c->fresh(), $this->manager->id);

        $this->expectException(ValidationException::class);
        $service->budgetControl($c->fresh(), $this->manager->id);
    }

    /** Le visa est possible après contrôle budgétaire, par un TROISIÈME acteur distinct. */
    public function test_visa_after_budget_control(): void
    {
        $service = app(CommitmentService::class);
        $c = $this->prepared();
        $service->submit($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $service->budgetControl($c->fresh(), $this->controller->id);

        $this->actingAs($this->financialVisa);
        $service->approve($c->fresh(), $this->financialVisa->id);

        $this->assertSame('approved', $c->fresh()->status);
    }

    /** SoD inter-étapes : le viseur ne peut pas être le responsable du contrôle budgétaire. */
    public function test_visa_distinct_from_budget_controller(): void
    {
        $service = app(CommitmentService::class);
        $c = $this->prepared();
        $service->submit($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $service->budgetControl($c->fresh(), $this->controller->id);

        $this->expectException(ValidationException::class);
        $service->approve($c->fresh(), $this->controller->id);
    }
}
