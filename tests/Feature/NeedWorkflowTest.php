<?php

namespace Tests\Feature;

use App\Enums\NeedStatus;
use App\Livewire\Besoins\Index;
use App\Livewire\Besoins\Wizard;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Delegation;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\NeedValidationResolverService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Lot 2 « État de Besoins » — Workflow multi-niveaux & statuts.
 *
 * Circuit : draft → submitted → in_review → approved, avec retour (returned), rejet et annulation.
 * Validateurs N1/N2 déterminés par la structure organisationnelle (DSG-DSI-SED).
 */
class NeedWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $reviewer;

    private User $validator;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->exercise = Exercise::current();
        $this->requester = User::query()->where('username', 's.mba')->firstOrFail();
        $this->reviewer = User::query()->where('username', 'n.odoua')->firstOrFail();
        $this->validator = User::query()->where('username', 'd.dsi')->firstOrFail();

        $this->actingAs($this->requester);
    }

    private function draftNeed(): Need
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')
            ->firstOrFail();
        $org = OrganizationUnit::query()->where('code', 'DSG-DSI-SED')->firstOrFail();

        return app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-WF-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin workflow',
            'need_type' => 'services',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => 1_000_000, 'estimated_amount' => 1_000_000]],
        ], $this->requester->id);
    }

    private function submitted(): Need
    {
        $need = $this->draftNeed();
        app(NeedService::class)->submit($need->fresh());

        return $need->fresh(['assignedN1User', 'assignedN2User']);
    }

    private function inReview(): Need
    {
        $need = $this->submitted();
        $this->actingAs($this->reviewer);
        app(NeedService::class)->review($need->fresh(), $this->reviewer->id);

        return $need->fresh();
    }

    /** draft → submitted horodate la soumission et assigne les validateurs. */
    public function test_submit_transitions_to_submitted_and_assigns_validators(): void
    {
        $need = $this->draftNeed();
        app(NeedService::class)->submit($need->fresh());

        $fresh = $need->fresh(['assignedN1User', 'assignedN2User']);
        $this->assertSame('submitted', $fresh->status);
        $this->assertNotNull($fresh->submitted_at);
        $this->assertSame($this->reviewer->id, $fresh->assigned_n1_user_id);
        $this->assertSame($this->validator->id, $fresh->assigned_n2_user_id);
    }

    /** SoD : le demandeur ne peut pas valider son propre besoin. */
    public function test_requester_cannot_approve_own_need(): void
    {
        $need = $this->submitted();

        $this->expectException(ValidationException::class);
        app(NeedService::class)->approve($need->fresh(), $this->requester->id);
    }

    /** Un valideur N2 habilité approuve après revue N1. */
    public function test_distinct_validator_approves_after_review(): void
    {
        $need = $this->inReview();

        $this->actingAs($this->validator);
        $result = app(NeedService::class)->approve($need->fresh(), $this->validator->id);

        $this->assertSame('approved', $result->status);
        $this->assertSame($this->validator->id, $result->validated_by);
    }

    /** N2 direct possible pour un valideur N2 habilité sans passage par N1. */
    public function test_directeur_can_direct_n2_approve_without_n1(): void
    {
        $need = $this->submitted();

        $this->actingAs($this->validator);
        $result = app(NeedService::class)->approve($need->fresh(), $this->validator->id);

        $this->assertSame('approved', $result->status);
        $this->assertDatabaseHas('need_validation_logs', [
            'need_id' => $need->id,
            'decision' => 'approve_direct',
        ]);
        $this->assertDatabaseHas('need_validation_logs', [
            'need_id' => $need->id,
            'decision' => 'skipped_implicit',
        ]);
    }

    /** Un chef de service peut revoir son propre besoin (N1). */
    public function test_chef_can_review_own_need(): void
    {
        $org = OrganizationUnit::query()->where('code', 'DSG-DSI-SED')->firstOrFail();
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')
            ->firstOrFail();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-WF-CHEF-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin chef service',
            'need_type' => 'services',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => 500_000, 'estimated_amount' => 500_000]],
        ], $this->reviewer->id);

        app(NeedService::class)->submit($need->fresh());

        $this->actingAs($this->reviewer);
        $result = app(NeedService::class)->review($need->fresh(), $this->reviewer->id);

        $this->assertSame('in_review', $result->status);
    }

    /** La validation finale transforme automatiquement le besoin en engagement à traiter. */
    public function test_approve_spawns_commitment_to_process(): void
    {
        $need = $this->inReview();

        $this->actingAs($this->validator);
        app(NeedService::class)->approve($need->fresh(), $this->validator->id);

        $this->assertDatabaseHas('commitments', [
            'need_id' => $need->id,
            'status' => 'to_process',
        ]);
        $this->assertDatabaseHas('need_validation_logs', [
            'need_id' => $need->id,
            'decision' => 'transformed_to_commitment',
        ]);
    }

    /** Circuit à deux niveaux : le réviseur N1 ne peut pas assurer la validation finale. */
    public function test_reviewer_cannot_be_final_validator(): void
    {
        $need = $this->inReview();
        $this->assertSame('in_review', $need->status);

        $this->actingAs($this->reviewer);
        $this->expectException(ValidationException::class);
        app(NeedService::class)->approve($need->fresh(), $this->reviewer->id);
    }

    /** Un acteur hors périmètre ne peut pas valider. */
    public function test_outsider_cannot_review(): void
    {
        $need = $this->submitted();
        $outsider = User::query()->where('username', 'cfinancier')->firstOrFail();

        $this->actingAs($outsider);
        $this->expectException(ValidationException::class);
        app(NeedService::class)->review($need->fresh(), $outsider->id);
    }

    /** Le retour renvoie au demandeur puis rouvre la soumission (boucle de correction). */
    public function test_return_reopens_submission(): void
    {
        $need = $this->submitted();

        $this->actingAs($this->reviewer);
        app(NeedService::class)->returnForCorrection($need->fresh(), $this->reviewer->id, 'Justification insuffisante.');
        $this->assertSame('returned', $need->fresh()->status);

        $this->actingAs($this->requester);
        app(NeedService::class)->submit($need->fresh());
        $this->assertSame('submitted', $need->fresh()->status);
    }

    /** Le motif de retour est obligatoire. */
    public function test_return_requires_reason(): void
    {
        $need = $this->submitted();

        $this->actingAs($this->reviewer);
        $this->expectException(ValidationException::class);
        app(NeedService::class)->returnForCorrection($need->fresh(), $this->reviewer->id, '   ');
    }

    /** Le rejet trace le motif dans l'historique des statuts. */
    public function test_reject_records_reason_in_history(): void
    {
        $need = $this->submitted();

        $this->actingAs($this->reviewer);
        app(NeedService::class)->reject($need->fresh(), $this->reviewer->id, 'Hors périmètre budgétaire.');

        $this->assertSame('rejected', $need->fresh()->status);
        $this->assertDatabaseHas('status_histories', [
            'entity_id' => $need->id,
            'new_status' => 'rejected',
            'reason' => 'Hors périmètre budgétaire.',
        ]);
        $this->assertDatabaseHas('need_validation_logs', [
            'need_id' => $need->id,
            'level' => 'n1',
            'decision' => 'reject',
        ]);
    }

    /** Le demandeur annule un besoin avant validation. */
    public function test_requester_cancels_before_validation(): void
    {
        $need = $this->submitted();

        app(NeedService::class)->cancel($need->fresh(), $this->requester->id, 'Besoin caduc.');
        $this->assertSame('cancelled', $need->fresh()->status);
    }

    /** Un besoin validé ne peut plus être annulé. */
    public function test_cannot_cancel_after_approval(): void
    {
        $need = $this->inReview();
        $this->actingAs($this->validator);
        app(NeedService::class)->approve($need->fresh(), $this->validator->id);

        $this->expectException(ValidationException::class);
        app(NeedService::class)->cancel($need->fresh(), $this->validator->id);
    }

    /** La soumission exige au moins une ligne. */
    public function test_submit_requires_a_line(): void
    {
        $need = $this->draftNeed();
        $need->lines()->delete();

        $this->expectException(ValidationException::class);
        app(NeedService::class)->submit($need->fresh());
    }

    /** Le statut approuvé s'appuie sur le vocabulaire NeedStatus. */
    public function test_status_maps_to_enum(): void
    {
        $need = $this->inReview();
        $this->actingAs($this->validator);
        $approved = app(NeedService::class)->approve($need->fresh(), $this->validator->id);

        $this->assertSame(NeedStatus::Approved, $approved->statusEnum());
    }

    /** La modale de motif (écran liste) rejette le besoin via le composant Livewire. */
    public function test_index_reason_modal_rejects(): void
    {
        $need = $this->submitted();
        $this->actingAs($this->reviewer);

        Livewire::test(Index::class)
            ->call('openReason', 'reject', $need->id)
            ->set('reasonText', 'Motif de rejet via interface.')
            ->call('confirmReason')
            ->assertHasNoErrors();

        $this->assertSame('rejected', $need->fresh()->status);
    }

    /** Un motif vide bloque la confirmation (validation Livewire). */
    public function test_index_reason_modal_requires_reason(): void
    {
        $need = $this->submitted();
        $this->actingAs($this->reviewer);

        Livewire::test(Index::class)
            ->call('openReason', 'return', $need->id)
            ->set('reasonText', '')
            ->call('confirmReason')
            ->assertHasErrors('reasonText');

        $this->assertSame('submitted', $need->fresh()->status);
    }

    /** Le wizard rend l'écran d'un besoin soumis avec la revue N1 (pas l'approbation directe). */
    public function test_wizard_renders_for_submitted_need(): void
    {
        $need = $this->submitted();
        $this->actingAs($this->reviewer);

        Livewire::test(Wizard::class, ['need' => $need])
            ->assertOk()
            ->assertSee('Prendre en revue')
            ->assertSee('Valider (N2 direct)');
    }

    /** Le demandeur ne voit pas les boutons de validation sur son propre besoin. */
    public function test_wizard_hides_validation_for_requester(): void
    {
        $need = $this->submitted();

        Livewire::test(Wizard::class, ['need' => $need])
            ->assertOk()
            ->assertSee('En attente de validation')
            ->assertDontSee('Approuver')
            ->assertDontSee('Prendre en revue');
    }

    /** L'assistant compte 9 étapes ; la navigation est libre et bornée (Lot 6). */
    public function test_wizard_has_nine_steps(): void
    {
        $need = $this->submitted();
        $this->actingAs($this->reviewer);

        Livewire::test(Wizard::class, ['need' => $need])
            ->assertSet('step', 1)
            ->assertSee('Synthèse')
            ->assertSee('Circuit')
            ->assertSee('Décision')
            ->call('goToStep', 9)->assertSet('step', 9)->assertSee('Étape 9')
            ->call('goToStep', 10)->assertSet('step', 9)
            ->call('goToStep', 5)->assertSet('step', 5)->assertSee('Synthèse financière');
    }
}
