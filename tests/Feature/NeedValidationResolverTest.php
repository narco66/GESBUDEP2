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
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NeedValidationResolverTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $chefService;

    private User $directeur;

    private OrganizationUnit $serviceUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->requester = User::query()->where('username', 's.mba')->firstOrFail();
        $this->chefService = User::query()->where('username', 'n.odoua')->firstOrFail();
        $this->directeur = User::query()->where('username', 'd.dsi')->firstOrFail();
        $this->serviceUnit = OrganizationUnit::query()->where('code', 'DSG-DSI-SED')->firstOrFail();
    }

    public function test_resolves_n1_chef_service_and_n2_directeur_for_dsi_service(): void
    {
        $need = $this->createNeed();
        $resolver = app(NeedValidationResolverService::class);

        $assigned = $resolver->assignValidators($need);

        $this->assertSame($this->chefService->id, $assigned->assigned_n1_user_id);
        $this->assertSame($this->directeur->id, $assigned->assigned_n2_user_id);
    }

    public function test_expert_delegate_can_review_with_active_delegation(): void
    {
        $need = $this->createNeed();
        $role = Role::query()->where('name', 'chef-de-service')->firstOrFail();

        $delegateReviewer = User::query()->create([
            'username' => 'delegue.n1',
            'email' => 'delegue.n1@ceeac.int',
            'display_name' => 'Expert délégataire N1',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $delegateReviewer->assignRole('chef-de-service');

        Delegation::query()->create([
            'delegator_id' => $this->chefService->id,
            'delegate_id' => $delegateReviewer->id,
            'role_id' => $role->id,
            'organization_unit_id' => $this->serviceUnit->id,
            'validation_level' => 'n1',
            'start_at' => now()->subDay(),
            'end_at' => now()->addMonth(),
            'status' => 'active',
            'approved_by' => $this->chefService->id,
        ]);

        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($delegateReviewer);

        $result = app(NeedService::class)->review($need->fresh(), $delegateReviewer->id);
        $this->assertSame('in_review', $result->status);
        $this->assertDatabaseHas('need_validation_logs', [
            'need_id' => $need->id,
            'user_id' => $delegateReviewer->id,
            'level' => 'n1',
            'authorization_mode' => 'delegate',
        ]);
    }

    public function test_expired_delegation_cannot_validate(): void
    {
        $need = $this->createNeed();
        $role = Role::query()->where('name', 'chef-de-service')->firstOrFail();

        $delegate = User::query()->create([
            'username' => 'delegue.exp',
            'email' => 'delegue.exp@ceeac.int',
            'display_name' => 'Délégataire expiré',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $delegate->assignRole('chef-de-service');

        Delegation::query()->create([
            'delegator_id' => $this->chefService->id,
            'delegate_id' => $delegate->id,
            'role_id' => $role->id,
            'organization_unit_id' => $this->serviceUnit->id,
            'validation_level' => 'n1',
            'start_at' => now()->subMonths(2),
            'end_at' => now()->subMonth(),
            'status' => 'active',
            'approved_by' => $this->chefService->id,
        ]);

        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($delegate);

        $this->expectException(ValidationException::class);
        app(NeedService::class)->review($need->fresh(), $delegate->id);
    }

    private function createNeed(): Need
    {
        $exercise = Exercise::current();
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')
            ->firstOrFail();

        $this->actingAs($this->requester);

        return app(NeedService::class)->create([
            'exercise_id' => $exercise->id,
            'reference' => 'EB-RES-'.uniqid(),
            'organization_unit_id' => $this->serviceUnit->id,
            'budget_line_id' => $line->id,
            'subject' => 'Test résolution validateurs',
            'need_type' => 'services',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => 1000, 'estimated_amount' => 1000]],
        ], $this->requester->id);
    }
}
