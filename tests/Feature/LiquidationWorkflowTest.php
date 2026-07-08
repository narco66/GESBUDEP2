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
use App\Notifications\LiquidationDecisionNotification;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 2 « Liquidation » — Workflow multi-niveaux, statuts, SoD, retour/rejet/refus/suspension.
 */
class LiquidationWorkflowTest extends TestCase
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
            'reference' => 'EB-L2-'.(++$this->seq),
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
            'reference' => 'CTR-L2-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        return $c->fresh();
    }

    private function liquidation(float $amount = 20_000_000): Liquidation
    {
        return app(LiquidationService::class)->createFromCommitment(
            $this->approvedCommitment($amount)->fresh(),
            ['gross_amount' => $amount, 'reference' => 'LIQ-W'.(++$this->seq)],
        );
    }

    /** Le circuit soumission → validation fonctionne et horodate la soumission. */
    public function test_submit_then_validate(): void
    {
        $liq = $this->liquidation();
        $service = app(LiquidationService::class);

        $service->submit($liq->fresh());
        $fresh = $liq->fresh();
        $this->assertSame('submitted', $fresh->status);
        $this->assertNotNull($fresh->submitted_at);

        $this->actingAs($this->controller);
        $validated = $service->validate($fresh);
        $this->assertSame('validated', $validated->status);
        $this->assertSame($this->controller->id, $validated->validated_by);
    }

    /** SoD : le créateur ne peut pas retourner/valider sa propre liquidation. */
    public function test_maker_cannot_return_own_liquidation(): void
    {
        $liq = $this->liquidation();

        $this->expectException(ValidationException::class);
        // Acteur courant = manager (créateur) → SoD sur le retour.
        app(LiquidationService::class)->returnForCorrection($liq->fresh(), 'Merci de corriger le montant');
    }

    /** Un retour pour correction exige un motif. */
    public function test_return_requires_reason(): void
    {
        $liq = $this->liquidation();
        $this->actingAs($this->controller);

        $this->expectException(ValidationException::class);
        app(LiquidationService::class)->returnForCorrection($liq->fresh(), '   ');
    }

    /** Le rejet motivé notifie le gestionnaire et arrête le dossier. */
    public function test_reject_notifies_manager(): void
    {
        Notification::fake();
        $liq = $this->liquidation();

        $this->actingAs($this->controller);
        $rejected = app(LiquidationService::class)->reject($liq->fresh(), 'Pièces non conformes');

        $this->assertSame('rejected', $rejected->status);
        Notification::assertSentTo($this->manager, LiquidationDecisionNotification::class,
            fn ($n) => $n->decision === 'rejected' && $n->reference === $liq->reference);
    }

    /** Refus de visa et suspension motivés changent l'état en conséquence. */
    public function test_refuse_visa_and_suspend(): void
    {
        // Liquidations créées par le gestionnaire ; décisions prises par le contrôleur (SoD).
        $liq1 = $this->liquidation();
        $liq2 = $this->liquidation();

        $this->actingAs($this->controller);
        $refused = app(LiquidationService::class)->refuseVisa($liq1->fresh(), 'Visa refusé : calcul erroné');
        $this->assertSame('visa_refused', $refused->status);

        $suspended = app(LiquidationService::class)->suspend($liq2->fresh(), 'En attente d\'un complément');
        $this->assertSame('suspended', $suspended->status);
    }

    /** Un retour puis une resoumission ramènent le dossier au contrôle. */
    public function test_returned_can_be_resubmitted(): void
    {
        $liq = $this->liquidation();
        $service = app(LiquidationService::class);

        $this->actingAs($this->controller);
        $service->returnForCorrection($liq->fresh(), 'Corriger la référence facture');
        $this->assertSame('returned', $liq->fresh()->status);

        $this->actingAs($this->manager);
        $resubmitted = $service->submit($liq->fresh());
        $this->assertSame('submitted', $resubmitted->status);
    }
}
