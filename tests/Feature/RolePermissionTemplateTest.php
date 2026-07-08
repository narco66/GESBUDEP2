<?php

namespace Tests\Feature;

use App\Services\Security\RolePermissionTemplateService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Modèles prédéfinis de permissions par rôle CEEAC : source unique cohérente avec le seeder, séparation
 * des fonctions garantie (aucun modèle ne mélange de fonctions incompatibles), métadonnées de permission.
 */
class RolePermissionTemplateTest extends TestCase
{
    use RefreshDatabase;

    private RolePermissionTemplateService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->svc = app(RolePermissionTemplateService::class);
    }

    /** Les 16 rôles CEEAC ont un modèle et il correspond aux permissions réellement attribuées (seeder). */
    public function test_templates_match_seeded_roles(): void
    {
        foreach ($this->svc->ceeacDefinitions() as $def) {
            $role = Role::findByName($def['role']);
            $assigned = $role->permissions->pluck('name')->sort()->values()->all();
            $recommended = collect($this->svc->recommendedFor($def['role']))->sort()->values()->all();

            $this->assertSame($assigned, $recommended, "Modèle divergent pour {$def['role']}");
            $this->assertTrue($this->svc->hasTemplate($def['role']));
        }
    }

    /** Aucun modèle recommandé ne contient de permission incompatible avec la filière du rôle (SoD). */
    public function test_templates_respect_separation_of_duties(): void
    {
        foreach ($this->svc->templatedRoles() as $role) {
            $recommended = $this->svc->recommendedFor($role);
            $forbidden = $this->svc->forbiddenFor($role, $recommended);

            $this->assertSame([], $forbidden, "Le modèle de {$role} contient des permissions incompatibles : ".implode(', ', $forbidden));
        }
    }

    /** Les fonctions incompatibles clés sont bien détectées et les rôles fonctionnels n'ont pas de modèle. */
    public function test_forbidden_detection_and_no_template_for_functional_roles(): void
    {
        // Un contrôleur financier ne doit pas exécuter les paiements.
        $this->assertContains('payments.create', $this->svc->forbiddenFor('controleur-financier', ['payments.create', 'commitments.legal']));
        // Un comptable ne doit pas ordonnancer.
        $this->assertContains('payment_orders.validate', $this->svc->forbiddenFor('comptable-ceeac', ['payment_orders.validate']));

        $this->assertFalse($this->svc->hasTemplate('initiateur'));
        $this->assertNull($this->svc->recommendedFor('initiateur'));
    }

    /** Métadonnées : module, description lisible et détection des permissions sensibles. */
    public function test_permission_metadata(): void
    {
        $this->assertSame('Engagement', $this->svc->moduleOf('commitments.validate'));
        $this->assertSame('Paiement', $this->svc->moduleOf('payments.create'));
        $this->assertStringContainsString('Valider', $this->svc->describe('commitments.validate'));

        $this->assertTrue($this->svc->isSensitive('payments.create'));
        $this->assertTrue($this->svc->isSensitive('commitments.validate'));
        $this->assertFalse($this->svc->isSensitive('needs.view'));
    }
}
