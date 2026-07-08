<?php

namespace Tests\Feature;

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
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Circuits de validation N1/N2 pour la Présidence et la Vice-Présidence de la Commission.
 */
class NeedPresidenceValidationTest extends TestCase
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

    // --- Présidence ---------------------------------------------------------

    public function test_pres_expert_creates_need(): void
    {
        $need = $this->createNeed('DPRES-CAB-SCOUR', $this->user('pres.expert'));
        $this->assertSame('draft', $need->status);
    }

    public function test_pres_chef_validates_n1(): void
    {
        $need = $this->submitNeed('DPRES-CAB-SCOUR', $this->user('pres.expert'));
        $this->actingAs($this->user('pres.chef'));
        $result = app(NeedService::class)->review($need->fresh(), $this->user('pres.chef')->id);
        $this->assertSame('in_review', $result->status);
    }

    public function test_pres_conseiller_validates_n1_on_conseillers_service(): void
    {
        $need = $this->submitNeed('DPRES-CAB-CONS', $this->user('pres.expert.cons'));
        $this->actingAs($this->user('pres.conseiller'));
        $result = app(NeedService::class)->review($need->fresh(), $this->user('pres.conseiller')->id);
        $this->assertSame('in_review', $result->status);
    }

    public function test_pres_dircab_validates_n2_and_spawns_commitment(): void
    {
        $need = $this->submitNeed('DPRES-CAB-SCOUR', $this->user('pres.expert'));
        $this->actingAs($this->user('pres.chef'));
        app(NeedService::class)->review($need->fresh(), $this->user('pres.chef')->id);

        Notification::fake();
        $this->actingAs($this->user('pres.dircab'));
        app(NeedService::class)->approve($need->fresh(), $this->user('pres.dircab')->id);

        $this->assertDatabaseHas('commitments', ['need_id' => $need->id, 'status' => 'to_process']);
        $this->assertSame($this->user('pres.dircab')->id, $need->fresh()->assigned_n2_user_id);
    }

    public function test_pres_need_not_validated_by_vp_dircab(): void
    {
        $need = $this->submitNeed('DPRES-CAB-SCOUR', $this->user('pres.expert'));
        $this->actingAs($this->user('vp.dircab'));
        $this->expectException(ValidationException::class);
        app(NeedService::class)->approve($need->fresh(), $this->user('vp.dircab')->id);
    }

    public function test_pres_need_not_validated_by_acc_agent(): void
    {
        $need = $this->submitNeed('DPRES-CAB-SCOUR', $this->user('pres.expert'));
        $this->actingAs($this->user('acc.agent'));
        $this->expectException(ValidationException::class);
        app(NeedService::class)->approve($need->fresh(), $this->user('acc.agent')->id);
    }

    // --- Vice-Présidence ----------------------------------------------------

    public function test_vp_expert_creates_need(): void
    {
        $need = $this->createNeed('DVPRES-CAB-CE', $this->user('vp.expert'));
        $this->assertSame('draft', $need->status);
    }

    public function test_vp_charge_etudes_validates_n1(): void
    {
        $need = $this->submitNeed('DVPRES-CAB-CE', $this->user('vp.expert'));
        $this->actingAs($this->user('vp.charge'));
        $result = app(NeedService::class)->review($need->fresh(), $this->user('vp.charge')->id);
        $this->assertSame('in_review', $result->status);
    }

    public function test_vp_dircab_validates_n2(): void
    {
        $need = $this->submitNeed('DVPRES-CAB-CE', $this->user('vp.expert'));
        $this->actingAs($this->user('vp.charge'));
        app(NeedService::class)->review($need->fresh(), $this->user('vp.charge')->id);

        $this->actingAs($this->user('vp.dircab'));
        $result = app(NeedService::class)->approve($need->fresh(), $this->user('vp.dircab')->id);
        $this->assertSame('approved', $result->status);
    }

    public function test_vp_need_not_validated_by_pres_chef(): void
    {
        $need = $this->submitNeed('DVPRES-CAB-CE', $this->user('vp.expert'));
        $this->actingAs($this->user('pres.chef'));
        $this->expectException(ValidationException::class);
        app(NeedService::class)->review($need->fresh(), $this->user('pres.chef')->id);
    }

    public function test_vp_n2_direct_finalizes_and_spawns_commitment(): void
    {
        $need = $this->submitNeed('DVPRES-CAB-CE', $this->user('vp.expert'));
        $this->actingAs($this->user('vp.dircab'));
        app(NeedService::class)->approve($need->fresh(), $this->user('vp.dircab')->id);

        $this->assertSame('approved', $need->fresh()->status);
        $this->assertDatabaseHas('commitments', ['need_id' => $need->id, 'status' => 'to_process']);
    }

    // --- Transversal --------------------------------------------------------

    public function test_active_delegate_can_validate_n1_on_presidence(): void
    {
        $need = $this->submitNeed('DPRES-CAB-SCOUR', $this->user('pres.expert'));
        $service = OrganizationUnit::query()->where('code', 'DPRES-CAB-SCOUR')->firstOrFail();
        $role = Role::query()->where('name', 'chef-de-service')->firstOrFail();

        $delegate = User::query()->create([
            'username' => 'pres.delegue',
            'email' => 'pres.delegue@ceeac.int',
            'display_name' => 'Délégataire Présidence',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $delegate->assignRole('chef-de-service');

        Delegation::query()->create([
            'delegator_id' => $this->user('pres.chef')->id,
            'delegate_id' => $delegate->id,
            'role_id' => $role->id,
            'organization_unit_id' => $service->id,
            'validation_level' => 'n1',
            'start_at' => now()->subDay(),
            'end_at' => now()->addMonth(),
            'status' => 'active',
            'approved_by' => $this->user('pres.chef')->id,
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

    public function test_validation_history_is_complete_for_presidence(): void
    {
        $need = $this->submitNeed('DPRES-CAB-SCOUR', $this->user('pres.expert'));
        $this->actingAs($this->user('pres.chef'));
        app(NeedService::class)->review($need->fresh(), $this->user('pres.chef')->id);
        $this->actingAs($this->user('pres.dircab'));
        app(NeedService::class)->approve($need->fresh(), $this->user('pres.dircab')->id);

        $this->assertDatabaseHas('need_validation_logs', ['need_id' => $need->id, 'level' => 'n1', 'decision' => 'review']);
        $this->assertDatabaseHas('need_validation_logs', ['need_id' => $need->id, 'level' => 'n2', 'decision' => 'approve']);
        $this->assertDatabaseHas('need_validation_logs', ['need_id' => $need->id, 'decision' => 'transformed_to_commitment']);
    }

    public function test_resolver_assigns_exclusive_n2_for_presidence(): void
    {
        $need = $this->submitNeed('DPRES-CAB-SCOUR', $this->user('pres.expert'));
        $circuit = app(NeedValidationResolverService::class)->describeCircuit($need);

        $this->assertSame('presidence', $circuit['circuit']);
        $this->assertSame('DPRES-CAB', $circuit['root_code']);
        $this->assertSame($this->user('pres.dircab')->id, $need->fresh()->assigned_n2_user_id);
    }

    public function test_resolver_assigns_exclusive_n2_for_vice_presidence(): void
    {
        $need = $this->submitNeed('DVPRES-CAB-CE', $this->user('vp.expert'));
        $circuit = app(NeedValidationResolverService::class)->describeCircuit($need);

        $this->assertSame('vice_presidence', $circuit['circuit']);
        $this->assertSame($this->user('vp.dircab')->id, $need->fresh()->assigned_n2_user_id);
    }

    public function test_acc_circuit_unaffected_by_presidence_rules(): void
    {
        $need = $this->submitNeed('DPRES-ACC-SCPT', $this->user('acc.expert'));
        $circuit = app(NeedValidationResolverService::class)->describeCircuit($need);

        $this->assertSame('agence_comptable', $circuit['circuit']);
        $this->assertSame($this->user('acc.agent')->id, $need->fresh()->assigned_n2_user_id);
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
            'reference' => 'EB-PRES-'.(++$this->seq),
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
