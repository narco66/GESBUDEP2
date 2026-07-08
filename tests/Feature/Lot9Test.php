<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\OrganizationVersion;
use App\Models\User;
use App\Models\UserAssignment;
use App\Services\Audit\AuditService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Lot9Test extends TestCase
{
    use RefreshDatabase;

    public function test_initiator_sees_only_needs_in_assigned_org_unit(): void
    {
        $this->seed(DatabaseSeeder::class);

        $exercise = Exercise::current();
        $version = OrganizationVersion::query()
            ->where('exercise_id', $exercise->id)
            ->where('status', 'active')
            ->firstOrFail();

        $apps = OrganizationUnit::query()->where('version_id', $version->id)->where('code', 'DAPPS')->firstOrFail();
        $dsi = OrganizationUnit::query()->where('version_id', $version->id)->where('code', 'DSG-DSI')->firstOrFail();

        $initiator = User::query()->create([
            'username' => 'init01',
            'email' => 'init01@ceeac.int',
            'display_name' => 'Initiateur Test',
            'password' => bcrypt('password'),
            'status' => 'active',
        ]);
        $initiator->assignRole(Role::findByName('initiateur', 'web'));

        UserAssignment::query()->create([
            'user_id' => $initiator->id,
            'organization_unit_id' => $apps->id,
            'start_date' => now()->toDateString(),
            'is_primary' => true,
            'status' => 'active',
        ]);

        Need::query()->create([
            'exercise_id' => $exercise->id,
            'organization_unit_id' => $dsi->id,
            'budget_line_id' => Need::query()->first()->budget_line_id,
            'currency_id' => Need::query()->first()->currency_id,
            'reference' => 'EB-TEST-SCOPE-001',
            'subject' => 'Besoin hors périmètre',
            'need_type' => 'goods',
            'priority' => 'medium',
            'estimated_amount' => 1000,
            'status' => 'draft',
            'requester_id' => $initiator->id,
            'created_by' => $initiator->id,
        ]);

        $token = $initiator->createToken('test')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/v1/needs?per_page=100');

        $response->assertOk();
        $references = collect($response->json('data'))->pluck('reference');

        $this->assertTrue($references->contains('EB-2026-0001'));
        $this->assertFalse($references->contains('EB-TEST-SCOPE-001'));
    }

    public function test_audit_logs_form_a_hash_chain(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->actingAs($user);

        $service = app(AuditService::class);
        $first = $service->log('created', null, null, ['test' => 1]);
        $second = $service->log('updated', null, null, ['test' => 2]);

        $this->assertNotNull($first->hash_chain);
        $this->assertNotNull($second->hash_chain);
        $this->assertNotSame($first->hash_chain, $second->hash_chain);
        $this->assertSame(64, strlen($second->hash_chain));
    }
}
