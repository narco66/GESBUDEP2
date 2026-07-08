<?php

namespace Tests\Feature;

use App\Livewire\Besoins\Form;
use App\Livewire\Besoins\Index;
use App\Livewire\Shared\DocumentAttachments;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Currency;
use App\Models\DocumentLink;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Expenditure\NeedService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Non-régression module « État de besoin » — persistance brouillons, pièces jointes,
 * autorisations et filtres de liste.
 */
class NeedDraftPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private User $expert;

    private User $chefService;

    private User $otherExpert;

    private Exercise $exercise;

    private OrganizationUnit $orgA;

    private OrganizationUnit $orgB;

    private BudgetLine $budgetLine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');

        $this->exercise = Exercise::current();
        $units = OrganizationUnit::query()
            ->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))
            ->orderBy('code')
            ->take(2)
            ->get();
        $this->orgA = $units[0];
        $this->orgB = $units[1];

        $versionId = Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id;
        $this->budgetLine = BudgetLine::query()->where('budget_version_id', $versionId)->firstOrFail();

        $this->expert = $this->makeUser('expert.a', 'expert', $this->orgA);
        $this->otherExpert = $this->makeUser('expert.b', 'expert', $this->orgB);
        $this->chefService = $this->makeUser('chef.a', 'chef-de-service', $this->orgA);
    }

    private function makeUser(string $username, string $role, OrganizationUnit $org): User
    {
        $user = User::query()->create([
            'username' => $username,
            'email' => "{$username}@ceeac.int",
            'display_name' => ucfirst($username),
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->assignRole($role);
        $user->assignments()->create([
            'organization_unit_id' => $org->id,
            'start_date' => now()->toDateString(),
            'is_primary' => true,
            'status' => 'active',
        ]);

        return $user;
    }

    private function draftPayload(): array
    {
        return [
            'subject' => 'Besoin test persistance',
            'need_type' => 'services',
            'priority' => 'medium',
            'organization_unit_id' => $this->orgA->id,
            'budget_line_id' => $this->budgetLine->id,
            'justification' => 'Justification test',
            'lines' => [[
                'item_type' => 'services',
                'description' => 'Prestation test',
                'quantity' => 1,
                'unit_price' => 500_000,
                'estimated_amount' => 500_000,
            ]],
        ];
    }

    /** 1-4 : Expert crée un brouillon, se déconnecte/reconnecte, le retrouve en liste et en édition. */
    public function test_expert_draft_persists_after_relogin_and_appears_in_my_drafts_filter(): void
    {
        $this->actingAs($this->expert);

        Livewire::test(Form::class)
            ->set('subject', 'Besoin test persistance')
            ->set('need_type', 'services')
            ->set('priority', 'medium')
            ->set('organization_unit_id', $this->orgA->id)
            ->set('budget_line_id', $this->budgetLine->id)
            ->set('lines', [[
                'description' => 'Prestation test', 'item_type' => 'services',
                'unit_of_measure' => 'U', 'quantity' => '1', 'unit_price' => '500000',
                'budget_line_id' => (string) $this->budgetLine->id, 'specifications' => '',
            ]])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $need = Need::query()->where('subject', 'Besoin test persistance')->first();
        $this->assertNotNull($need);
        $this->assertSame('draft', $need->status);
        $this->assertSame($this->expert->id, $need->requester_id);

        auth()->logout();
        $this->actingAs($this->expert);

        Livewire::test(Index::class)
            ->set('scopeFilter', 'my_drafts')
            ->assertSee('Besoin test persistance');

        $this->get(route('depense.besoins.edit', $need))
            ->assertOk()
            ->assertSee('Besoin test persistance');
    }

    /** 5-8 : Données et modifications persistent après reconnexion. */
    public function test_draft_modifications_persist_after_relogin(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-DRAFT-001',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        $this->actingAs($this->expert);

        Livewire::test(Form::class, ['need' => $need])
            ->set('subject', 'Besoin modifié après reconnexion')
            ->call('saveDraft')
            ->assertHasNoErrors();

        auth()->logout();
        $this->actingAs($this->expert);

        $this->assertSame('Besoin modifié après reconnexion', $need->fresh()->subject);
    }

    /** 6-7 : Pièces jointes visibles après reconnexion. */
    public function test_attachments_remain_visible_after_relogin(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-DRAFT-002',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        $this->actingAs($this->expert);

        Livewire::test(DocumentAttachments::class, ['entityType' => 'Need', 'entityId' => $need->id])
            ->set('uploadFiles', [UploadedFile::fake()->create('devis.pdf', 100, 'application/pdf')])
            ->assertHasNoErrors();

        $this->assertSame(1, DocumentLink::query()->where('entity_id', $need->id)->count());

        auth()->logout();
        $this->actingAs($this->expert);

        Livewire::test(DocumentAttachments::class, ['entityType' => 'Need', 'entityId' => $need->id])
            ->assertSee('devis.pdf');
    }

    /** 13 : Mise à jour sans nouveau fichier conserve les pièces existantes. */
    public function test_updating_draft_without_new_file_keeps_attachments(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-DRAFT-003',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        $this->actingAs($this->expert);

        Livewire::test(DocumentAttachments::class, ['entityType' => 'Need', 'entityId' => $need->id])
            ->set('uploadFiles', [UploadedFile::fake()->create('piece.pdf', 100, 'application/pdf')]);

        Livewire::test(Form::class, ['need' => $need])
            ->set('observations', 'Observations mises à jour')
            ->call('saveDraft');

        $this->assertSame(1, DocumentLink::query()->where('entity_id', $need->id)->count());
    }

    /** 9 : Utilisateur sans permission ne peut pas modifier. */
    public function test_unauthorized_user_cannot_edit_need(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-DRAFT-004',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        $this->actingAs($this->otherExpert)
            ->get(route('depense.besoins.edit', $need))
            ->assertNotFound();
    }

    /** 10 : Chef de service habilité consulte les besoins de son service. */
    public function test_chef_service_sees_service_needs(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-DRAFT-005',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        $this->actingAs($this->chefService);

        Livewire::test(Index::class)
            ->set('scopeFilter', 'my_service')
            ->assertSee($need->reference);
    }

    /** Chef de service voit un besoin soumis par un expert du même service. */
    public function test_chef_service_sees_expert_submitted_need(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-SUBMIT-CHEF',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        app(NeedService::class)->submit($need);

        $this->actingAs($this->chefService);

        Livewire::test(Index::class)
            ->set('scopeFilter', 'pending_action')
            ->assertSee($need->reference);
    }

    /** Sans affectation org, le chef ne voit pas les besoins des autres. */
    public function test_chef_without_assignment_cannot_see_peer_submitted_needs(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-SUBMIT-NOASSIGN',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        app(NeedService::class)->submit($need);

        $unassignedChef = $this->makeUser('chef.unassigned', 'chef-de-service', $this->orgB);
        $unassignedChef->assignments()->delete();

        $this->actingAs($unassignedChef);

        Livewire::test(Index::class)
            ->set('scopeFilter', 'pending_action')
            ->assertDontSee($need->reference);
    }

    /** 11 : Besoin retourné corrigeable via l'écran de correction. */
    public function test_returned_need_can_be_corrected(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-DRAFT-006',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);
        $need->update(['status' => 'returned', 'current_step' => 'returned']);

        $this->actingAs($this->expert)
            ->get(route('depense.besoins.correct', $need))
            ->assertOk();
    }

    /** 12 : Besoin approuvé non modifiable sans réouverture. */
    public function test_approved_need_cannot_be_edited_via_form(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-DRAFT-007',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);
        $need->update(['status' => 'approved', 'current_step' => 'approved']);

        $this->actingAs($this->expert)
            ->get(route('depense.besoins.edit', $need))
            ->assertRedirect(route('depense.besoins.show', $need));
    }

    /** 14 : Suppression explicite d'un brouillon. */
    public function test_draft_deletion_requires_explicit_action(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-DRAFT-008',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        $this->actingAs($this->expert);

        Livewire::test(Index::class)
            ->call('deleteDraft', $need->id);

        $this->assertSoftDeleted($need);
    }

    /** 15 : Création journalisée dans audit_logs. */
    public function test_need_creation_is_audited(): void
    {
        $before = AuditLog::query()->count();

        app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-DRAFT-009',
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        $this->assertGreaterThan($before, AuditLog::query()->count());
        $this->assertTrue(AuditLog::query()->where('entity_type', 'Need')->where('action', 'created')->exists());
    }

    /** Brouillon personnel visible même si unité org hors périmètre standard (données legacy). */
    public function test_own_draft_visible_even_when_org_unit_outside_standard_scope(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-DRAFT-LEGACY',
            'organization_unit_id' => $this->orgB->id,
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        $scope = app(OrganizationScopeService::class);
        $found = $scope->scopeNeeds(Need::query(), $this->expert)->find($need->id);

        $this->assertNotNull($found, 'Le brouillon personnel doit rester accessible à son auteur.');
    }

    /** Besoin soumis par le demandeur : la fiche reste accessible après soumission. */
    public function test_submitted_own_need_remains_viewable_after_submit(): void
    {
        $need = app(NeedService::class)->create(array_merge($this->draftPayload(), [
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-SUBMIT-VIEW',
            'organization_unit_id' => $this->orgB->id,
            'currency_id' => Currency::query()->where('code', 'XAF')->value('id'),
        ]), $this->expert->id);

        $this->actingAs($this->expert);

        Livewire::test(Form::class, ['need' => $need])
            ->call('submitForValidation')
            ->assertHasNoErrors();

        $need->refresh();
        $this->assertSame('submitted', $need->status);

        $this->get(route('depense.besoins.show', $need))
            ->assertOk()
            ->assertSee('Besoin test persistance');
    }

    /** Impossible d'enregistrer un nouveau brouillon hors périmètre org. */
    public function test_cannot_save_new_draft_with_out_of_scope_organization_unit(): void
    {
        $this->actingAs($this->expert);

        Livewire::test(Form::class)
            ->set('subject', 'Hors périmètre')
            ->set('need_type', 'services')
            ->set('priority', 'medium')
            ->set('organization_unit_id', $this->orgB->id)
            ->call('saveDraft')
            ->assertHasErrors(['organization_unit_id']);
    }
}
