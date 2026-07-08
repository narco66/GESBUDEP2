<?php

namespace Tests\Feature;

use App\Models\AuthorizationLog;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Security\AccessDecisionService;
use App\Services\Security\PositionAssignmentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Rôles/habilitations CEEAC — Lot 7 : moteur de décision d'accès composite (§6) et journal
 * authorization_logs. Combine permission effective, incompatibilité, SoD, périmètre et plafond.
 */
class AccessDecisionTest extends TestCase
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

    private function rolePermission(string $roleName): string
    {
        return Role::query()->where('name', $roleName)->firstOrFail()->permissions()->pluck('name')->firstOrFail();
    }

    /** Décision favorable + trace au journal. */
    public function test_allows_and_journalizes(): void
    {
        $user = $this->user();
        $user->assignRole('controleur-financier');
        $perm = $this->rolePermission('controleur-financier');

        $decision = app(AccessDecisionService::class)->decide($user, $perm);

        $this->assertTrue($decision->allowed);
        $this->assertSame(1, AuthorizationLog::query()->where('user_id', $user->id)->where('decision', 'allowed')->count());
    }

    /** Permission insuffisante ⇒ refus « permission » journalisé, et assert() lève. */
    public function test_denies_missing_permission(): void
    {
        $user = $this->user(); // aucun rôle
        $svc = app(AccessDecisionService::class);

        $decision = $svc->decide($user, 'commitments.validate');
        $this->assertFalse($decision->allowed);
        $this->assertSame('permission', $decision->reason);
        $this->assertSame(1, AuthorizationLog::query()->where('decision', 'denied')->where('reason', 'permission')->count());

        $this->expectException(ValidationException::class);
        $svc->assert($user, 'commitments.validate');
    }

    /** Le périmètre organisationnel descendant borne la décision. */
    public function test_denies_out_of_perimeter(): void
    {
        $user = $this->user();
        app(PositionAssignmentService::class)->assign($user, 'PST-DIRECTEUR', 'DSG-DSI');
        $perm = $this->rolePermission('directeur');
        $svc = app(AccessDecisionService::class);

        $inside = OrganizationUnit::query()->where('code', 'DSG-DSI')->value('id');
        $outside = OrganizationUnit::query()->where('code', 'DPRES-ACC')->value('id');

        $this->assertTrue($svc->decide($user, $perm, ['organization_unit_id' => $inside])->allowed);

        $denied = $svc->decide($user, $perm, ['organization_unit_id' => $outside]);
        $this->assertFalse($denied->allowed);
        $this->assertSame('scope_org', $denied->reason);
    }

    /** Plafond et séparation des fonctions maker-checker. */
    public function test_denies_over_limit_and_sod(): void
    {
        $user = $this->user();
        $user->assignRole('expert');
        $perm = $this->rolePermission('expert');
        $svc = app(AccessDecisionService::class);

        // Dans le plafond expert (5 M).
        $this->assertTrue($svc->decide($user, $perm, ['operation' => 'commitment', 'amount' => 3_000_000])->allowed);

        // Au-dessus : refus « limit » + escalade.
        $over = $svc->decide($user, $perm, ['operation' => 'commitment', 'amount' => 10_000_000]);
        $this->assertFalse($over->allowed);
        $this->assertSame('limit', $over->reason);
        $this->assertSame('chef-de-service', $over->escalation['ref']);

        // Maker-checker : l'initiateur ne peut pas valider sa propre opération.
        $sod = $svc->decide($user, $perm, ['maker_id' => $user->id]);
        $this->assertFalse($sod->allowed);
        $this->assertSame('sod', $sod->reason);
    }
}
