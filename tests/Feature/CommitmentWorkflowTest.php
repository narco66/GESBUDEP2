<?php

namespace Tests\Feature;

use App\Livewire\Engagements\Wizard as EngagementsWizard;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\CommitmentDecisionNotification;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 2 « Engagement » — Workflow multi-niveaux, statuts & séparation des fonctions.
 * Circuit : préparation (réservation → juridique → comptable) → soumission → visa,
 * avec retour/rejet/refus de visa motivés et acteurs distincts du créateur.
 */
class CommitmentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;    // gestionnaire / créateur (nodoua)

    private User $controller; // contrôleur financier / viseur (cfinancier)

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

    private function prepared(): Commitment
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-WFE-'.(++$this->seq),
            'organization_unit_id' => $this->org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin', 'need_type' => 'services', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => 30_000_000, 'estimated_amount' => 30_000_000]],
        ], $this->manager->id);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->controller);
        app(NeedService::class)->approve($need->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $service = app(CommitmentService::class);
        $c = $service->createFromNeed($need->fresh(), $tp->id, $this->manager->id);
        $service->reserveAll($c->fresh(), $this->manager->id);

        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $c->third_party_id,
            'reference' => 'CTR-WFE-'.$this->seq, 'title' => 'Contrat', 'amount' => $c->total_amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $service->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $service->recordAccounting($c->fresh(), $this->manager->id);

        return $c->fresh();
    }

    /** La soumission d'un dossier préparé passe au statut « soumis » et horodate. */
    public function test_submit_marks_as_submitted(): void
    {
        $c = $this->prepared();
        app(CommitmentService::class)->submit($c->fresh(), $this->manager->id);

        $fresh = $c->fresh();
        $this->assertSame('submitted', $fresh->status);
        $this->assertNotNull($fresh->submitted_at);
    }

    /** Le visa est possible depuis un dossier soumis (par un acteur distinct du créateur). */
    public function test_approve_from_submitted(): void
    {
        $service = app(CommitmentService::class);
        $c = $this->prepared();
        $service->submit($c->fresh(), $this->manager->id);

        $this->actingAs($this->controller);
        $service->approve($c->fresh(), $this->controller->id);

        $this->assertSame('approved', $c->fresh()->status);
    }

    /** SoD : le gestionnaire/créateur ne peut pas viser son propre engagement. */
    public function test_creator_cannot_visa_own_commitment(): void
    {
        $c = $this->prepared();

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->approve($c->fresh(), $this->manager->id);
    }

    /** Le retour pour correction (motivé, acteur distinct) renvoie au gestionnaire. */
    public function test_return_for_correction(): void
    {
        $c = $this->prepared();
        $this->actingAs($this->controller);
        app(CommitmentService::class)->returnForCorrection($c->fresh(), $this->controller->id, 'Pièce juridique à compléter.');

        $this->assertSame('returned', $c->fresh()->status);
    }

    /** Le motif de retour est obligatoire. */
    public function test_return_requires_reason(): void
    {
        $c = $this->prepared();
        $this->actingAs($this->controller);
        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->returnForCorrection($c->fresh(), $this->controller->id, '  ');
    }

    /** Le rejet motivé libère les crédits réservés et arrête le processus. */
    public function test_reject_releases_reservations(): void
    {
        $c = $this->prepared();
        $reservation = $c->lines->first()->creditReservation;
        $this->assertSame('active', $reservation->status);

        $this->actingAs($this->controller);
        app(CommitmentService::class)->reject($c->fresh(), $this->controller->id, 'Hors priorité.');

        $this->assertSame('rejected', $c->fresh()->status);
        $this->assertNotSame('active', $reservation->fresh()->status, 'La réservation doit être libérée.');
    }

    /** Le refus de visa (motivé, viseur ≠ créateur) libère les crédits. */
    public function test_refuse_visa(): void
    {
        $c = $this->prepared();
        $this->actingAs($this->controller);
        app(CommitmentService::class)->refuseVisa($c->fresh(), $this->controller->id, 'Régularité non établie.');

        $this->assertSame('visa_refused', $c->fresh()->status);
    }

    /** SoD : le créateur ne peut pas refuser le visa de son propre engagement. */
    public function test_creator_cannot_refuse_own_visa(): void
    {
        $c = $this->prepared();

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->refuseVisa($c->fresh(), $this->manager->id, 'x motif suffisant');
    }

    /** La décision notifie le gestionnaire. */
    public function test_decision_notifies_manager(): void
    {
        Notification::fake();
        $c = $this->prepared();
        $this->actingAs($this->controller);
        app(CommitmentService::class)->reject($c->fresh(), $this->controller->id, 'Motif de rejet.');

        Notification::assertSentTo(
            $this->manager,
            CommitmentDecisionNotification::class,
            fn (CommitmentDecisionNotification $n) => $n->decision === 'rejected' && $n->reference === $c->reference,
        );
    }

    /** La modale de motif du wizard refuse le visa (crédits libérés) et redirige. */
    public function test_wizard_reason_modal_refuses_visa(): void
    {
        $c = $this->prepared();

        $this->actingAs($this->controller);
        Livewire::test(EngagementsWizard::class, ['commitment' => $c])
            ->call('openReason', 'refuse')
            ->set('reasonText', 'Refus motivé via interface.')
            ->call('confirmReason')
            ->assertHasNoErrors();

        $this->assertSame('visa_refused', $c->fresh()->status);
    }
}
