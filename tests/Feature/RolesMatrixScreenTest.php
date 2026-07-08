<?php

namespace Tests\Feature;

use App\Livewire\Administration\RolesIndex;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Security\RolePermissionTemplateService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Écran Rôles & permissions : présélection recommandée, contrôle d'autorisation serveur, journalisation,
 * confirmation avant suppression massive, avertissement d'incompatibilité.
 */
class RolesMatrixScreenTest extends TestCase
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

    public function test_forbidden_for_non_admin(): void
    {
        Livewire::actingAs($this->nonAdmin)->test(RolesIndex::class)->assertForbidden();
    }

    public function test_apply_recommended_preselects_template(): void
    {
        $selected = Livewire::actingAs($this->admin)
            ->test(RolesIndex::class)
            ->call('selectRole', 'controleur-financier')
            ->call('applyRecommended')
            ->get('selected');

        $this->assertContains('commitments.legal', $selected);   // visa financier recommandé
        $this->assertNotContains('needs.create', $selected);     // initiation NON recommandée pour le CF
        $this->assertNotContains('payments.create', $selected);  // exécution NON recommandée pour le CF
    }

    public function test_save_syncs_and_journalizes(): void
    {
        $role = Role::findByName('expert');
        $recommended = app(RolePermissionTemplateService::class)->recommendedFor('expert');
        $reduced = array_slice($recommended, 0, count($recommended) - 1); // retire 1 permission (< seuil massif)

        Livewire::actingAs($this->admin)
            ->test(RolesIndex::class)
            ->call('selectRole', 'expert')
            ->set('selected', $reduced)
            ->call('attemptSave')
            ->assertSet('showRemovalConfirm', false);

        $this->assertSame(count($reduced), $role->fresh()->permissions()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'role.permissions_updated')->exists());
    }

    public function test_mass_removal_requires_confirmation(): void
    {
        $role = Role::findByName('expert');
        $before = $role->permissions()->count();

        $component = Livewire::actingAs($this->admin)
            ->test(RolesIndex::class)
            ->call('selectRole', 'expert')
            ->set('selected', [])          // tout retirer ⇒ suppression massive
            ->call('attemptSave')
            ->assertSet('showRemovalConfirm', true);

        // Rien n'est enregistré tant que non confirmé.
        $this->assertSame($before, $role->fresh()->permissions()->count());

        $component->call('confirmRemoval')->assertSet('showRemovalConfirm', false);
        $this->assertSame(0, $role->fresh()->permissions()->count());
    }

    public function test_incompatible_permission_triggers_warning(): void
    {
        Livewire::actingAs($this->admin)
            ->test(RolesIndex::class)
            ->call('selectRole', 'controleur-financier')
            ->call('applyRecommended')
            ->set('selected', ['commitments.legal', 'payments.create']) // paiement = incompatible CF
            ->assertSee('incompatibles avec la filière');
    }
}
