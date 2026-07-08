<?php

namespace Tests\Feature;

use App\Models\RoleProfile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Rôles/habilitations CEEAC — Lot 1 (fondations) : les 16 rôles institutionnels sont créés comme bundles
 * de permissions superposés au modèle fonctionnel, avec profils (catégorie/grade/mapping), sans altérer
 * les 12 rôles fonctionnels existants ni la séparation des filières.
 */
class CeeacRolesFoundationTest extends TestCase
{
    use RefreshDatabase;

    private const CEEAC_ROLES = [
        'expert', 'chef-de-service', 'directeur', 'commissaire', 'secretaire-general',
        'vice-president', 'president', 'expert-budget', 'chef-service-budget', 'directeur-budget',
        'expert-controle-financier', 'chef-service-controle-financier', 'controleur-financier',
        'comptable-ceeac', 'chef-service-comptabilite', 'agent-comptable',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::query()->create([
            'username' => 'u-'.uniqid(), 'email' => uniqid().'@ceeac.int',
            'display_name' => 'Test', 'password' => Hash::make('x'), 'status' => 'active', 'email_verified_at' => now(),
        ]);
        $user->assignRole($role);

        return $user;
    }

    /** Les 16 rôles CEEAC sont créés avec leur profil institutionnel. */
    public function test_sixteen_roles_and_profiles_created(): void
    {
        foreach (self::CEEAC_ROLES as $role) {
            $this->assertTrue(Role::query()->where('name', $role)->exists(), "Rôle {$role} manquant.");
        }
        $this->assertSame(16, RoleProfile::query()->count());

        $directeurBudget = RoleProfile::query()->where('code', 'directeur-budget')->firstOrFail();
        $this->assertSame('budget', $directeurBudget->category);
        $this->assertSame(3, $directeurBudget->grade_level);
        $this->assertSame('DSG-DPPB', $directeurBudget->default_org_code);

        // Permissions institutionnelles créées.
        foreach (['institutional.approve', 'institutional.sign', 'delegations.grant'] as $perm) {
            $this->assertTrue(Permission::query()->where('name', $perm)->exists());
        }
    }

    /** Les bundles reflètent les responsabilités et interdictions par filière. */
    public function test_role_bundles_respect_separation(): void
    {
        // Un expert prépare le besoin mais ne valide pas / ne paie pas.
        $expert = $this->userWithRole('expert');
        $this->assertTrue($expert->can('needs.create'));
        $this->assertFalse($expert->can('needs.validate'));
        $this->assertFalse($expert->can('payments.validate'));
        $this->assertFalse($expert->can('commitments.validate'));

        // Le contrôleur financier accorde le visa mais ne paie pas.
        $cf = $this->userWithRole('controleur-financier');
        $this->assertTrue($cf->can('commitments.validate'));
        $this->assertFalse($cf->can('payments.validate'));
        $this->assertFalse($cf->can('payment_orders.take_charge'));

        // L'agent comptable prend en charge/paie mais n'accorde pas le visa financier.
        $ac = $this->userWithRole('agent-comptable');
        $this->assertTrue($ac->can('payment_orders.take_charge'));
        $this->assertTrue($ac->can('payments.validate'));
        $this->assertFalse($ac->can('commitments.validate'));

        // Le président n'est pas un super-administrateur technique.
        $president = $this->userWithRole('president');
        $this->assertTrue($president->can('institutional.approve'));
        $this->assertFalse($president->can('payments.reconcile'));
        $this->assertFalse($president->can('commitments.validate'));
        $this->assertFalse($president->can('users.manage'));
    }

    /** Les 12 rôles fonctionnels existants ne sont pas altérés (comptable garde payments.reconcile). */
    public function test_functional_roles_untouched(): void
    {
        $comptable = $this->userWithRole('comptable'); // rôle fonctionnel, ≠ comptable-ceeac
        $this->assertTrue($comptable->can('payments.reconcile'));

        // Le mapping ancien→nouveau est tracé.
        $agentComptable = RoleProfile::query()->where('code', 'agent-comptable')->firstOrFail();
        $this->assertContains('comptable', $agentComptable->mapped_from);
    }
}
