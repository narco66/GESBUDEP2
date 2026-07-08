<?php

namespace Tests\Feature;

use App\Livewire\Administration\AccessSimulator;
use App\Livewire\Administration\HabilitationsMatrix;
use App\Models\RoleProfile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Rôles/habilitations CEEAC — Lot 8 : écrans d'administration (matrice des habilitations) et simulateur
 * d'accès. Vérifie le rendu, le gating par permission et la restitution des décisions du moteur.
 */
class HabilitationsScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $nonAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->nonAdmin = User::query()->where('username', 'initiateur')->firstOrFail();
    }

    public function test_matrix_renders_for_admin_and_shows_role_permissions(): void
    {
        $profile = RoleProfile::query()->whereHas('role', fn ($q) => $q->where('name', 'controleur-financier'))->firstOrFail();

        Livewire::actingAs($this->admin)
            ->test(HabilitationsMatrix::class)
            ->assertOk()
            ->assertSee('Rôles hiérarchiques')
            ->assertSee('controleur-financier')
            ->assertSee('Contrôle financier')          // libellé de filière
            ->call('selectRole', $profile->id)
            ->assertSee('Permissions —');
    }

    public function test_matrix_is_forbidden_for_non_admin(): void
    {
        Livewire::actingAs($this->nonAdmin)
            ->test(HabilitationsMatrix::class)
            ->assertForbidden();
    }

    public function test_simulator_reports_allowed_and_denied(): void
    {
        // Personne sans rôle : la permission demandée est refusée (motif « permission »).
        $noRole = User::query()->create([
            'username' => 'sim-'.uniqid(), 'email' => uniqid().'@ceeac.int',
            'display_name' => 'Sans rôle', 'password' => bcrypt('x'), 'status' => 'active', 'email_verified_at' => now(),
        ]);

        Livewire::actingAs($this->admin)
            ->test(AccessSimulator::class)
            ->set('userId', $noRole->id)
            ->set('permission', 'commitments.validate')
            ->call('simulate')
            ->assertSet('result.allowed', false)
            ->assertSee('REFUSÉ');

        // L'administrateur détient roles.manage : autorisé.
        Livewire::actingAs($this->admin)
            ->test(AccessSimulator::class)
            ->set('userId', $this->admin->id)
            ->set('permission', 'roles.manage')
            ->call('simulate')
            ->assertSet('result.allowed', true)
            ->assertSee('AUTORISÉ');
    }

    public function test_simulator_is_forbidden_for_non_admin(): void
    {
        Livewire::actingAs($this->nonAdmin)
            ->test(AccessSimulator::class)
            ->assertForbidden();
    }
}
