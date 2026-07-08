<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_is_public(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonStructure(['status', 'app', 'version']);
    }

    public function test_login_returns_token_for_valid_user(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\AdminUserSeeder::class);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'narcisse.odoua@ceeac.int',
            'password' => 'GESBUDEP2026!',
            'device_name' => 'test',
        ]);

        $response->assertOk()->assertJsonStructure(['token', 'token_type', 'user']);
    }

    public function test_budget_summary_requires_authentication(): void
    {
        $this->getJson('/api/v1/budget/summary')->assertUnauthorized();
    }
}
