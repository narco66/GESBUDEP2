<?php

namespace Tests\Feature;

use App\Enums\UserAssignmentStatus;
use App\Livewire\Administration\UserAssignmentsIndex;
use App\Models\AuditLog;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\UserAssignment;
use App\Services\Security\OrganizationScopeService;
use App\Services\Security\UserAssignmentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserAssignmentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $expert;

    private User $unauthorized;

    private OrganizationUnit $dept;

    private OrganizationUnit $direction;

    private OrganizationUnit $service;

    private OrganizationUnit $otherService;

    private Position $expertPosition;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->expert = User::query()->create([
            'username' => 'test.expert',
            'email' => 'test.expert@ceeac.int',
            'display_name' => 'Expert Test',
            'password' => Hash::make('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $this->expert->assignRole('expert');

        $this->unauthorized = User::query()->create([
            'username' => 'no.perm',
            'email' => 'no.perm@ceeac.int',
            'display_name' => 'Sans droit',
            'password' => Hash::make('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->direction = OrganizationUnit::query()->where('code', 'DSG-DSI')->firstOrFail();
        $this->service = OrganizationUnit::query()->where('code', 'DSG-DSI-SED')->firstOrFail();
        $this->otherService = OrganizationUnit::query()->where('code', 'DSG-DSI-SEM')->firstOrFail();
        $this->dept = OrganizationUnit::query()->where('code', 'DSG')->firstOrFail();
        $this->expertPosition = Position::query()->where('code', 'PST-EXPERT')->firstOrFail();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'user_id' => $this->expert->id,
            'department_id' => $this->dept->id,
            'direction_id' => $this->direction->id,
            'service_id' => $this->service->id,
            'position_id' => $this->expertPosition->id,
            'start_date' => now()->toDateString(),
            'is_primary' => true,
            'reason' => 'Affectation test',
        ], $overrides);
    }

    public function test_create_primary_assignment(): void
    {
        $this->actingAs($this->admin);
        $assignment = app(UserAssignmentService::class)->create($this->payload());

        $this->assertSame(UserAssignmentStatus::Active, $assignment->status);
        $this->assertTrue($assignment->is_primary);
        $this->assertSame($this->service->id, $assignment->organization_unit_id);
    }

    public function test_create_secondary_assignment(): void
    {
        $this->actingAs($this->admin);
        app(UserAssignmentService::class)->create($this->payload());
        $secondary = app(UserAssignmentService::class)->create($this->payload([
            'service_id' => $this->otherService->id,
            'is_primary' => false,
        ]));

        $this->assertFalse($secondary->is_primary);
        $this->assertSame(UserAssignmentStatus::Active, $secondary->status);
    }

    public function test_update_assignment(): void
    {
        $this->actingAs($this->admin);
        $assignment = app(UserAssignmentService::class)->create($this->payload());
        $updated = app(UserAssignmentService::class)->update($assignment, [
            'observations' => 'Observation mise à jour',
            'reason' => 'Motif modifié',
        ]);

        $this->assertSame('Observation mise à jour', $updated->observations);
    }

    /** Modification : passage d'une direction à un service enfant (régression édition). */
    public function test_update_can_move_from_direction_to_child_service(): void
    {
        $this->actingAs($this->admin);
        $assignment = app(UserAssignmentService::class)->create($this->payload([
            'service_id' => null,
            'direction_id' => $this->direction->id,
            'department_id' => $this->dept->id,
            'position_id' => null,
        ]));

        $this->assertSame($this->direction->id, $assignment->organization_unit_id);

        $updated = app(UserAssignmentService::class)->update($assignment, [
            'department_id' => $this->dept->id,
            'direction_id' => $this->direction->id,
            'service_id' => $this->otherService->id,
        ]);

        $this->assertSame($this->otherService->id, $updated->organization_unit_id);
    }

    public function test_end_assignment_preserves_history(): void
    {
        $this->actingAs($this->admin);
        $assignment = app(UserAssignmentService::class)->create($this->payload());
        app(UserAssignmentService::class)->end($assignment, 'Fin de mission');

        $this->assertSame(UserAssignmentStatus::Ended, $assignment->fresh()->status);
        $this->assertNotNull($assignment->fresh()->end_date);
        $this->assertDatabaseHas('user_assignments', ['id' => $assignment->id, 'status' => 'ended']);
    }

    public function test_transfer_creates_new_after_closing_old(): void
    {
        $this->actingAs($this->admin);
        $old = app(UserAssignmentService::class)->create($this->payload());
        $new = app(UserAssignmentService::class)->transfer($this->expert, $this->payload([
            'service_id' => $this->otherService->id,
            'reason' => 'Mutation interne',
        ]));

        $this->assertSame(UserAssignmentStatus::Ended, $old->fresh()->status);
        $this->assertSame(UserAssignmentStatus::Active, $new->status);
        $this->assertSame($this->otherService->id, $new->organization_unit_id);
    }

    public function test_history_retained_after_mutation(): void
    {
        $this->actingAs($this->admin);
        app(UserAssignmentService::class)->create($this->payload());
        app(UserAssignmentService::class)->transfer($this->expert, $this->payload([
            'service_id' => $this->otherService->id,
        ]));

        $this->assertSame(2, UserAssignment::query()->where('user_id', $this->expert->id)->count());
    }

    public function test_assignments_visible_after_relogin(): void
    {
        $this->actingAs($this->admin);
        app(UserAssignmentService::class)->create($this->payload());

        auth()->logout();
        $this->actingAs($this->admin);

        Livewire::test(UserAssignmentsIndex::class)
            ->set('filterUserId', $this->expert->id)
            ->assertSee('Expert Test')
            ->assertSee('SED');
    }

    public function test_duplicate_active_assignment_blocked(): void
    {
        $this->actingAs($this->admin);
        app(UserAssignmentService::class)->create($this->payload());

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(UserAssignmentService::class)->create($this->payload(['is_primary' => false]));
    }

    public function test_only_one_primary_active_per_user(): void
    {
        $this->actingAs($this->admin);
        $first = app(UserAssignmentService::class)->create($this->payload());
        $second = app(UserAssignmentService::class)->create($this->payload([
            'service_id' => $this->otherService->id,
            'is_primary' => true,
        ]));

        $this->assertFalse($first->fresh()->is_primary);
        $this->assertTrue($second->is_primary);
        $this->assertSame(1, UserAssignment::query()
            ->where('user_id', $this->expert->id)
            ->where('is_primary', true)
            ->currentlyActive()
            ->count());
    }

    public function test_service_must_belong_to_selected_direction(): void
    {
        $this->actingAs($this->admin);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(UserAssignmentService::class)->create($this->payload([
            'direction_id' => $this->direction->id,
            'service_id' => OrganizationUnit::query()->where('code', 'DAPPS')->value('id'),
        ]));
    }

    public function test_inactive_structure_rejected(): void
    {
        $this->actingAs($this->admin);
        OrganizationUnit::query()->whereKey($this->service->id)->update(['status' => 'inactive']);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(UserAssignmentService::class)->create($this->payload());
    }

    public function test_unauthorized_user_denied(): void
    {
        $this->actingAs($this->unauthorized)
            ->get(route('administration.assignments'))
            ->assertForbidden();
    }

    public function test_admin_can_access_assignments_screen(): void
    {
        $this->actingAs($this->admin)
            ->get(route('administration.assignments'))
            ->assertOk();
    }

    public function test_assignment_used_in_org_scope_filters(): void
    {
        $this->actingAs($this->admin);
        app(UserAssignmentService::class)->create($this->payload());

        $scope = app(OrganizationScopeService::class);
        $ids = $scope->organizationUnitIdsFor($this->expert);

        $this->assertContains($this->service->id, $ids);
    }

    public function test_roles_persist_after_assignment_update(): void
    {
        $this->actingAs($this->admin);
        $assignment = app(UserAssignmentService::class)->create($this->payload());
        $this->expert->assignRole('consultant');

        app(UserAssignmentService::class)->update($assignment, ['observations' => 'OK']);

        $this->assertTrue($this->expert->fresh()->hasRole('expert'));
        $this->assertTrue($this->expert->fresh()->hasRole('consultant'));
    }

    public function test_temporary_assignment_with_end_date(): void
    {
        $this->actingAs($this->admin);
        $assignment = app(UserAssignmentService::class)->create($this->payload([
            'end_date' => now()->addMonth()->toDateString(),
            'reason' => 'Intérim temporaire',
            'is_primary' => false,
        ]));

        $this->assertNotNull($assignment->end_date);
        $this->assertTrue($assignment->isCurrentlyActive());
    }

    public function test_overdue_assignments_expired_automatically(): void
    {
        $this->actingAs($this->admin);
        $assignment = app(UserAssignmentService::class)->create($this->payload([
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
            'is_primary' => false,
        ]));

        $count = app(UserAssignmentService::class)->expireOverdue();

        $this->assertGreaterThanOrEqual(1, $count);
        $this->assertSame(UserAssignmentStatus::Expired, $assignment->fresh()->status);
    }

    public function test_assignment_operations_are_audited(): void
    {
        $this->actingAs($this->admin);
        $before = AuditLog::query()->count();
        $assignment = app(UserAssignmentService::class)->create($this->payload());
        app(UserAssignmentService::class)->end($assignment, 'Test audit');

        $this->assertGreaterThan($before, AuditLog::query()->count());
        $this->assertTrue(AuditLog::query()->where('entity_type', 'UserAssignment')->exists());
    }

    public function test_chef_can_view_service_assignments(): void
    {
        $chef = User::query()->create([
            'username' => 'chef.test',
            'email' => 'chef.test@ceeac.int',
            'display_name' => 'Chef Test',
            'password' => Hash::make('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $chef->syncRoles(['chef-de-service']);
        $chef->assignments()->create([
            'organization_unit_id' => $this->service->id,
            'position_id' => Position::query()->where('code', 'PST-CHEF-SERVICE')->value('id'),
            'start_date' => now()->toDateString(),
            'is_primary' => true,
            'status' => 'active',
        ]);

        $this->actingAs($this->admin);
        app(UserAssignmentService::class)->create($this->payload());

        $this->actingAs($chef)
            ->get(route('administration.assignments'))
            ->assertOk();
    }

    public function test_dpres_intermediate_structures_include_attached_units(): void
    {
        $dpres = OrganizationUnit::query()->where('code', 'DPRES')->firstOrFail();
        $units = OrganizationUnit::query()->with('type')->where('status', 'active')->get();
        $hierarchy = app(\App\Services\Security\OrganizationUnitHierarchyService::class);

        $intermediates = $hierarchy->intermediatesForDepartment($units, $dpres->id);
        $codes = $intermediates->pluck('code')->all();

        $this->assertContains('DPRES-CAB', $codes);
        $this->assertContains('DPRES-ACC', $codes);
        $this->assertContains('DPRES-CFC', $codes);
        $this->assertContains('DPRES-BL', $codes);
        $this->assertContains('DPRES-AI', $codes);
        $this->assertNotContains('DPRES-CAB-DIRCAB', $codes);
    }

    public function test_can_assign_user_to_dpres_attached_structure(): void
    {
        $this->actingAs($this->admin);
        $dpres = OrganizationUnit::query()->where('code', 'DPRES')->firstOrFail();
        $acc = OrganizationUnit::query()->where('code', 'DPRES-ACC')->firstOrFail();
        $scf = OrganizationUnit::query()->where('code', 'DPRES-CFC-SCF')->firstOrFail();
        $cfc = OrganizationUnit::query()->where('code', 'DPRES-CFC')->firstOrFail();
        $comptablePosition = Position::query()->where('code', 'PST-COMPTABLE')->firstOrFail();
        $cfPosition = Position::query()->where('code', 'PST-CF')->firstOrFail();

        $accUser = User::query()->create([
            'username' => 'acc.test',
            'email' => 'acc.test@ceeac.int',
            'display_name' => 'Test ACC',
            'password' => Hash::make('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $scfUser = User::query()->create([
            'username' => 'scf.test',
            'email' => 'scf.test@ceeac.int',
            'display_name' => 'Test SCF',
            'password' => Hash::make('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $accAssignment = app(UserAssignmentService::class)->create($this->payload([
            'user_id' => $accUser->id,
            'department_id' => $dpres->id,
            'direction_id' => $acc->id,
            'service_id' => null,
            'position_id' => $cfPosition->id,
        ]));
        $this->assertSame($acc->id, $accAssignment->organization_unit_id);

        $scfAssignment = app(UserAssignmentService::class)->create($this->payload([
            'user_id' => $scfUser->id,
            'department_id' => $dpres->id,
            'direction_id' => $cfc->id,
            'service_id' => $scf->id,
            'position_id' => $comptablePosition->id,
            'is_primary' => false,
        ]));
        $this->assertSame($scf->id, $scfAssignment->organization_unit_id);
    }

    public function test_save_surfaces_role_conflict_in_modal(): void
    {
        $user = User::query()->create([
            'username' => 'cf.chef',
            'email' => 'cf.chef@ceeac.int',
            'display_name' => 'Chef CF Test',
            'password' => Hash::make('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('chef-service-controle-financier');

        $dpres = OrganizationUnit::query()->where('code', 'DPRES')->firstOrFail();
        $cfc = OrganizationUnit::query()->where('code', 'DPRES-CFC')->firstOrFail();
        $scf = OrganizationUnit::query()->where('code', 'DPRES-CFC-SCF')->firstOrFail();
        $chefPosition = Position::query()->where('code', 'PST-CHEF-SERVICE')->firstOrFail();

        $this->actingAs($this->admin);

        Livewire::test(UserAssignmentsIndex::class)
            ->call('openCreate')
            ->set('user_id', $user->id)
            ->set('department_id', $dpres->id)
            ->set('direction_id', $cfc->id)
            ->set('service_id', $scf->id)
            ->set('position_id', $chefPosition->id)
            ->set('start_date', now()->toDateString())
            ->call('save')
            ->assertHasErrors(['form'])
            ->assertSet('modalFeedback.type', 'danger')
            ->assertSee('Incompatibilité de fonctions');
    }
}
