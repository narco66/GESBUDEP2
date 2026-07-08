<?php

namespace Tests\Feature;

use App\Models\AssignmentScope;
use App\Models\OrganizationUnit;
use App\Models\RoleScope;
use App\Models\User;
use App\Services\Security\OrganizationScopeService;
use App\Services\Security\PositionAssignmentService;
use App\Services\Security\ScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Rôles/habilitations CEEAC — Lot 3 : périmètre organisationnel DESCENDANT (un directeur voit ses
 * services) et périmètres additionnels (role_scopes / assignment_scopes).
 */
class ScopePerimeterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function user(): User
    {
        return User::query()->create([
            'username' => 'u-'.uniqid(), 'email' => uniqid().'@ceeac.int',
            'display_name' => 'Test', 'password' => Hash::make('x'), 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }

    /** Un directeur affecté à une direction voit la direction ET ses services (descente hiérarchique). */
    public function test_descending_perimeter(): void
    {
        $user = $this->user();
        app(PositionAssignmentService::class)->assign($user, 'PST-DIRECTEUR', 'DSG-DSI');

        $ids = app(OrganizationScopeService::class)->organizationUnitIdsFor($user);
        $codes = OrganizationUnit::query()->whereIn('id', $ids)->pluck('code');

        $this->assertContains('DSG-DSI', $codes);
        $this->assertContains('DSG-DSI-SED', $codes);   // service enfant visible
        $this->assertContains('DSG-DSI-SEM', $codes);

        // Sans descente : uniquement l'unité directe.
        $flat = app(OrganizationScopeService::class)->organizationUnitIdsFor($user, false);
        $this->assertNotContains(
            OrganizationUnit::query()->where('code', 'DSG-DSI-SED')->value('id'),
            $flat,
        );
    }

    /** Les périmètres de rôle et d'affectation se combinent et bornent l'accès. */
    public function test_role_and_assignment_scopes(): void
    {
        $user = $this->user();
        $assignment = app(PositionAssignmentService::class)->assign($user, 'PST-COMPTABLE', 'DPRES-ACC');
        $role = Role::query()->where('name', 'comptable-ceeac')->firstOrFail();

        RoleScope::query()->create(['role_id' => $role->id, 'scope_type' => 'funding_source', 'scope_value' => 'BUDGET-PROPRE']);
        AssignmentScope::query()->create(['user_assignment_id' => $assignment->id, 'scope_type' => 'exercise', 'scope_value' => '2026']);

        $scope = app(ScopeService::class);

        $this->assertSame(['BUDGET-PROPRE'], $scope->valuesFor($user, 'funding_source'));
        $this->assertTrue($scope->allows($user, 'funding_source', 'BUDGET-PROPRE'));
        $this->assertFalse($scope->allows($user, 'funding_source', 'FONDS-EXTERNE'));

        $this->assertTrue($scope->allows($user, 'exercise', '2026'));
        $this->assertFalse($scope->allows($user, 'exercise', '2025'));

        // Type sans restriction → tout est autorisé.
        $this->assertNull($scope->valuesFor($user, 'project'));
        $this->assertTrue($scope->allows($user, 'project', 'PRJ-XYZ'));
    }
}
