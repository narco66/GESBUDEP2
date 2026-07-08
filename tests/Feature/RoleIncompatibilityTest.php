<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Security\PositionAssignmentService;
use App\Services\Security\RoleConflictService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Rôles/habilitations CEEAC — Lot 6 : matrice des incompatibilités de rôles (§29) et contrôles de
 * séparation des fonctions à l'attribution/affectation/cumul/signature.
 */
class RoleIncompatibilityTest extends TestCase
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

    /** La matrice par filières détecte les conflits inter-filières et épargne les cumuls légitimes. */
    public function test_matrix_flags_cross_filiere_conflicts(): void
    {
        $svc = app(RoleConflictService::class);

        // Conflits inter-filières (séparation des fonctions).
        $this->assertTrue($svc->areIncompatible('comptable-ceeac', 'president'));          // compta × ordonnateur
        $this->assertTrue($svc->areIncompatible('controleur-financier', 'expert-budget')); // CF × budget
        $this->assertTrue($svc->areIncompatible('auditeur', 'comptable'));                 // audit × compta

        // Cumuls autorisés : même filière ou rôle transverse.
        $this->assertFalse($svc->areIncompatible('expert', 'chef-de-service'));  // même filière opérationnelle
        $this->assertFalse($svc->areIncompatible('administrateur', 'president')); // transverse exempté

        $this->assertNotEmpty($svc->conflictsAmong(['expert', 'comptable-ceeac'])); // op × compta
    }

    /** Une affectation ne peut conférer un rôle incompatible avec ceux déjà détenus. */
    public function test_affectation_blocks_incompatible_role(): void
    {
        $user = $this->user();
        $svc = app(PositionAssignmentService::class);

        // Comptable (filière comptabilité) : OK.
        $svc->assign($user, 'PST-COMPTABLE', 'DPRES-ACC');
        $this->assertTrue($user->fresh()->hasRole('comptable-ceeac'));

        // Contrôleur financier (filière contrôle) sur la même personne : refusé.
        $this->expectException(ValidationException::class);
        $svc->assign($user, 'PST-CF', 'DPRES-CFC');
    }

    /** Contrôles de cumul (configuration) et de signature. */
    public function test_cumulation_and_signature_guards(): void
    {
        $svc = app(RoleConflictService::class);

        // Cumul légitime : ne lève pas.
        $svc->assertCanCumulate(['expert', 'directeur']);

        // Signataire cumulant deux filières incompatibles : signature refusée.
        $user = $this->user();
        $user->assignRole('comptable-ceeac');
        $user->assignRole('president'); // configuration forcée (hors garde d'affectation)

        $this->expectException(ValidationException::class);
        $svc->assertSignatureAllowed($user);
    }
}
