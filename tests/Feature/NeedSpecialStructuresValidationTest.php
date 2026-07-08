<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Delegation;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\NeedValidationResolverService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Circuits de validation N1/N2 pour les structures spécifiques CEEAC.
 */
class NeedSpecialStructuresValidationTest extends TestCase
{
    use RefreshDatabase;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->exercise = Exercise::current();
    }

    // --- Agence Comptable ---------------------------------------------------

    public function test_acc_expert_creates_need(): void
    {
        $need = $this->createNeed('DPRES-ACC-SCPT', $this->user('acc.expert'));
        $this->assertSame('draft', $need->status);
    }

    public function test_acc_chef_validates_n1(): void
    {
        $need = $this->submitNeed('DPRES-ACC-SCPT', $this->user('acc.expert'));
        $this->actingAs($this->user('acc.chef'));
        $result = app(NeedService::class)->review($need, $this->user('acc.chef')->id);
        $this->assertSame('in_review', $result->status);
        $this->assertSame($this->user('acc.chef')->id, $need->fresh()->assigned_n1_user_id);
    }

    public function test_acc_agent_comptable_validates_n2_and_spawns_commitment(): void
    {
        $need = $this->submitNeed('DPRES-ACC-SCPT', $this->user('acc.expert'));
        $this->actingAs($this->user('acc.chef'));
        app(NeedService::class)->review($need->fresh(), $this->user('acc.chef')->id);

        Notification::fake();
        $this->actingAs($this->user('acc.agent'));
        app(NeedService::class)->approve($need->fresh(), $this->user('acc.agent')->id);

        $this->assertDatabaseHas('commitments', ['need_id' => $need->id, 'status' => 'to_process']);
        $this->assertSame($this->user('acc.agent')->id, $need->fresh()->assigned_n2_user_id);
    }

    // --- Contrôle Financier Central -----------------------------------------

    public function test_cfc_expert_creates_need(): void
    {
        $need = $this->createNeed('DPRES-CFC-SCF', $this->user('cfc.expert'));
        $this->assertSame('draft', $need->status);
    }

    public function test_cfc_chef_validates_n1(): void
    {
        $need = $this->submitNeed('DPRES-CFC-SCF', $this->user('cfc.expert'));
        $this->actingAs($this->user('cfc.chef'));
        $result = app(NeedService::class)->review($need->fresh(), $this->user('cfc.chef')->id);
        $this->assertSame('in_review', $result->status);
    }

    public function test_cfc_controleur_validates_n2(): void
    {
        $need = $this->submitNeed('DPRES-CFC-SCF', $this->user('cfc.expert'));
        $this->actingAs($this->user('cfc.chef'));
        app(NeedService::class)->review($need->fresh(), $this->user('cfc.chef')->id);

        $this->actingAs($this->user('cfc.ctrl'));
        $result = app(NeedService::class)->approve($need->fresh(), $this->user('cfc.ctrl')->id);
        $this->assertSame('approved', $result->status);
    }

    public function test_cfc_need_not_validated_by_agent_comptable(): void
    {
        $need = $this->submitNeed('DPRES-CFC-SCF', $this->user('cfc.expert'));
        $this->actingAs($this->user('acc.agent'));
        $this->expectException(ValidationException::class);
        app(NeedService::class)->approve($need->fresh(), $this->user('acc.agent')->id);
    }

    // --- Audit Interne ------------------------------------------------------

    public function test_ai_expert_creates_need(): void
    {
        $need = $this->createNeed('DPRES-AI-SAI', $this->user('ai.expert'));
        $this->assertSame('draft', $need->status);
    }

    public function test_ai_chef_validates_n1(): void
    {
        $need = $this->submitNeed('DPRES-AI-SAI', $this->user('ai.expert'));
        $this->actingAs($this->user('ai.chef'));
        $result = app(NeedService::class)->review($need->fresh(), $this->user('ai.chef')->id);
        $this->assertSame('in_review', $result->status);
    }

    public function test_ai_auditeur_validates_n2(): void
    {
        $need = $this->submitNeed('DPRES-AI-SAI', $this->user('ai.expert'));
        $this->actingAs($this->user('ai.chef'));
        app(NeedService::class)->review($need->fresh(), $this->user('ai.chef')->id);

        $this->actingAs($this->user('ai.auditeur'));
        $result = app(NeedService::class)->approve($need->fresh(), $this->user('ai.auditeur')->id);
        $this->assertSame('approved', $result->status);
    }

    // --- Bureau de Liaison --------------------------------------------------

    public function test_bl_expert_creates_need(): void
    {
        $need = $this->createNeed('DPRES-BL-DEMO-S1', $this->user('bl.expert'));
        $this->assertSame('draft', $need->status);
    }

    public function test_bl_chef_validates_n1(): void
    {
        $need = $this->submitNeed('DPRES-BL-DEMO-S1', $this->user('bl.expert'));
        $this->actingAs($this->user('bl.chef'));
        $result = app(NeedService::class)->review($need->fresh(), $this->user('bl.chef')->id);
        $this->assertSame('in_review', $result->status);
    }

    public function test_bl_chef_structure_validates_n2(): void
    {
        $need = $this->submitNeed('DPRES-BL-DEMO-S1', $this->user('bl.expert'));
        $this->actingAs($this->user('bl.chef'));
        app(NeedService::class)->review($need->fresh(), $this->user('bl.chef')->id);

        $this->actingAs($this->user('bl.structure'));
        $result = app(NeedService::class)->approve($need->fresh(), $this->user('bl.structure')->id);
        $this->assertSame('approved', $result->status);
    }

    // --- Représentation -----------------------------------------------------

    public function test_rep_expert_creates_need(): void
    {
        $need = $this->createNeed('DENRADR-CRCGRE-S1', $this->user('rep.expert'));
        $this->assertSame('draft', $need->status);
    }

    public function test_rep_chef_validates_n1(): void
    {
        $need = $this->submitNeed('DENRADR-CRCGRE-S1', $this->user('rep.expert'));
        $this->actingAs($this->user('rep.chef'));
        $result = app(NeedService::class)->review($need->fresh(), $this->user('rep.chef')->id);
        $this->assertSame('in_review', $result->status);
    }

    public function test_rep_chef_structure_validates_n2(): void
    {
        $need = $this->submitNeed('DENRADR-CRCGRE-S1', $this->user('rep.expert'));
        $this->actingAs($this->user('rep.chef'));
        app(NeedService::class)->review($need->fresh(), $this->user('rep.chef')->id);

        $this->actingAs($this->user('rep.structure'));
        $result = app(NeedService::class)->approve($need->fresh(), $this->user('rep.structure')->id);
        $this->assertSame('approved', $result->status);
    }

    // --- Contrôles transverses ----------------------------------------------

    public function test_outsider_cannot_validate_n1_on_acc(): void
    {
        $need = $this->submitNeed('DPRES-ACC-SCPT', $this->user('acc.expert'));
        $this->actingAs($this->user('cfc.chef'));
        $this->expectException(ValidationException::class);
        app(NeedService::class)->review($need->fresh(), $this->user('cfc.chef')->id);
    }

    public function test_outsider_cannot_validate_n2_on_cfc(): void
    {
        $need = $this->submitNeed('DPRES-CFC-SCF', $this->user('cfc.expert'));
        $this->actingAs($this->user('ai.auditeur'));
        $this->expectException(ValidationException::class);
        app(NeedService::class)->approve($need->fresh(), $this->user('ai.auditeur')->id);
    }

    public function test_active_delegate_can_validate_n1(): void
    {
        $need = $this->submitNeed('DPRES-ACC-SCPT', $this->user('acc.expert'));
        $service = OrganizationUnit::query()->where('code', 'DPRES-ACC-SCPT')->firstOrFail();
        $role = Role::query()->where('name', 'chef-service-comptabilite')->firstOrFail();

        $delegate = User::query()->create([
            'username' => 'acc.delegue',
            'email' => 'acc.delegue@ceeac.int',
            'display_name' => 'Délégataire ACC',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $delegate->assignRole('chef-service-comptabilite');

        Delegation::query()->create([
            'delegator_id' => $this->user('acc.chef')->id,
            'delegate_id' => $delegate->id,
            'role_id' => $role->id,
            'organization_unit_id' => $service->id,
            'validation_level' => 'n1',
            'start_at' => now()->subDay(),
            'end_at' => now()->addMonth(),
            'status' => 'active',
            'approved_by' => $this->user('acc.chef')->id,
        ]);

        $this->actingAs($delegate);
        $result = app(NeedService::class)->review($need->fresh(), $delegate->id);
        $this->assertSame('in_review', $result->status);
        $this->assertDatabaseHas('need_validation_logs', [
            'need_id' => $need->id,
            'user_id' => $delegate->id,
            'authorization_mode' => 'delegate',
        ]);
    }

    public function test_expired_delegate_is_blocked(): void
    {
        $need = $this->submitNeed('DPRES-AI-SAI', $this->user('ai.expert'));
        $service = OrganizationUnit::query()->where('code', 'DPRES-AI-SAI')->firstOrFail();
        $role = Role::query()->where('name', 'chef-service-audit-interne')->firstOrFail();

        $delegate = User::query()->create([
            'username' => 'ai.delegue.exp',
            'email' => 'ai.delegue.exp@ceeac.int',
            'display_name' => 'Délégataire expiré AI',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $delegate->assignRole('chef-service-audit-interne');

        Delegation::query()->create([
            'delegator_id' => $this->user('ai.chef')->id,
            'delegate_id' => $delegate->id,
            'role_id' => $role->id,
            'organization_unit_id' => $service->id,
            'validation_level' => 'n1',
            'start_at' => now()->subMonths(2),
            'end_at' => now()->subMonth(),
            'status' => 'active',
            'approved_by' => $this->user('ai.chef')->id,
        ]);

        $this->actingAs($delegate);
        $this->expectException(ValidationException::class);
        app(NeedService::class)->review($need->fresh(), $delegate->id);
    }

    public function test_n2_direct_finalizes_and_spawns_commitment(): void
    {
        $need = $this->submitNeed('DPRES-CFC-SCF', $this->user('cfc.expert'));
        $this->actingAs($this->user('cfc.ctrl'));
        app(NeedService::class)->approve($need->fresh(), $this->user('cfc.ctrl')->id);

        $this->assertSame('approved', $need->fresh()->status);
        $this->assertDatabaseHas('commitments', ['need_id' => $need->id, 'status' => 'to_process']);
    }

    public function test_approved_need_copies_attachments_to_commitment(): void
    {
        $requester = $this->user('acc.expert');
        $need = $this->submitNeed('DPRES-ACC-SCPT', $requester);

        $doc = Document::query()->create([
            'exercise_id' => $this->exercise->id,
            'title' => 'Pièce test',
            'status' => 'active',
        ]);
        DocumentLink::query()->create([
            'document_id' => $doc->id,
            'entity_type' => 'Need',
            'entity_id' => $need->id,
            'relation_type' => 'attachment',
        ]);

        $this->actingAs($this->user('acc.chef'));
        app(NeedService::class)->review($need->fresh(), $this->user('acc.chef')->id);
        $this->actingAs($this->user('acc.agent'));
        app(NeedService::class)->approve($need->fresh(), $this->user('acc.agent')->id);

        $commitment = Commitment::query()->where('need_id', $need->id)->firstOrFail();
        $this->assertDatabaseHas('document_links', [
            'document_id' => $doc->id,
            'entity_type' => 'Commitment',
            'entity_id' => $commitment->id,
        ]);
    }

    public function test_validation_history_is_complete(): void
    {
        $need = $this->submitNeed('DPRES-AI-SAI', $this->user('ai.expert'));
        $this->actingAs($this->user('ai.chef'));
        app(NeedService::class)->review($need->fresh(), $this->user('ai.chef')->id);
        $this->actingAs($this->user('ai.auditeur'));
        app(NeedService::class)->approve($need->fresh(), $this->user('ai.auditeur')->id);

        $this->assertDatabaseHas('need_validation_logs', ['need_id' => $need->id, 'level' => 'n1', 'decision' => 'review']);
        $this->assertDatabaseHas('need_validation_logs', ['need_id' => $need->id, 'level' => 'n2', 'decision' => 'approve']);
        $this->assertDatabaseHas('need_validation_logs', ['need_id' => $need->id, 'decision' => 'transformed_to_commitment']);
    }

    public function test_resolver_assigns_exclusive_n2_for_acc(): void
    {
        $need = $this->submitNeed('DPRES-ACC-SCPT', $this->user('acc.expert'));
        $resolver = app(NeedValidationResolverService::class);
        $circuit = $resolver->describeCircuit($need);

        $this->assertSame('agence_comptable', $circuit['circuit']);
        $this->assertSame($this->user('acc.agent')->id, $need->fresh()->assigned_n2_user_id);
        $this->assertNotSame($this->user('cfc.ctrl')->id, $need->fresh()->assigned_n2_user_id);
    }

    public function test_notifications_sent_on_commitment_spawn(): void
    {
        Notification::fake();
        $need = $this->submitNeed('DPRES-ACC-SCPT', $this->user('acc.expert'));
        $this->actingAs($this->user('acc.agent'));
        app(NeedService::class)->approve($need->fresh(), $this->user('acc.agent')->id);

        Notification::assertSentTo(
            User::query()->where('status', 'active')->permission('commitments.create')->get(),
            \App\Notifications\CommitmentDecisionNotification::class,
        );
    }

    private function user(string $username): User
    {
        return User::query()->where('username', $username)->firstOrFail();
    }

    private function createNeed(string $orgCode, User $requester): Need
    {
        $org = OrganizationUnit::query()->where('code', $orgCode)->firstOrFail();
        $line = $this->budgetLine();

        $this->actingAs($requester);

        return app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-SS-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $line->id,
            'subject' => "Besoin {$orgCode}",
            'need_type' => 'services',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => 100_000, 'estimated_amount' => 100_000]],
        ], $requester->id);
    }

    private function submitNeed(string $orgCode, User $requester): Need
    {
        $need = $this->createNeed($orgCode, $requester);
        app(NeedService::class)->submit($need->fresh());

        return $need->fresh(['assignedN1User', 'assignedN2User']);
    }

    private function budgetLine(): BudgetLine
    {
        return BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')
            ->firstOrFail();
    }
}
