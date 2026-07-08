<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Integration\ErpSyncService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Lot12Test extends TestCase
{
    use RefreshDatabase;

    public function test_erp_sync_exports_payments(): void
    {
        $this->seed(DatabaseSeeder::class);

        $result = app(ErpSyncService::class)->exportPayments();

        $this->assertGreaterThanOrEqual(1, $result['exported']);
        $this->assertGreaterThanOrEqual(1, $result['accepted']);
    }

    public function test_erp_webhook_imports_partners(): void
    {
        $this->postJson('/api/v1/webhooks/erp', [
            'partners' => [
                ['code' => 'ERP-NEW-001', 'legal_name' => 'Fournisseur ERP Test', 'tax_id' => 'NIF123'],
            ],
        ])->assertOk()->assertJsonPath('imported', 1);

        $this->assertDatabaseHas('third_parties', ['code' => 'ERP-NEW-001']);
    }

    public function test_erp_api_sync_requires_auth(): void
    {
        $this->postJson('/api/v1/erp/sync')->assertUnauthorized();
    }

    public function test_erp_api_sync_for_admin(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'nodoua')->firstOrFail();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/erp/sync')
            ->assertOk()
            ->assertJsonStructure(['data' => ['partners', 'payments']]);
    }

    public function test_formation_page_is_accessible(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'nodoua')->firstOrFail();

        $this->actingAs($user)->get(route('formation'))->assertOk();
    }

    public function test_health_check_command_passes(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->artisan('gesbudep:health')->assertSuccessful();
    }

    public function test_erp_connector_panel_is_accessible(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'nodoua')->firstOrFail();

        $this->actingAs($user)->get(route('administration.integrations.erp'))->assertOk();
    }
}
