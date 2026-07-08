<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Security\ActingAssignmentService;
use App\Services\Security\DelegationService;
use App\Services\Security\EffectiveAuthorityService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Rôles/habilitations CEEAC — Lot 5 : délégations génériques APPLIQUÉES, intérims et suppléances. On ne
 * délègue que ce que l'on possède ; effet non rétroactif ; l'autorité effective combine permissions
 * propres + déléguées + conférées par intérim/suppléance.
 */
class DelegationAuthorityTest extends TestCase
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

    /** Un permission portée par un rôle CEEAC réel, pour éprouver la délégation. */
    private function rolePermission(string $roleName): string
    {
        $perm = Role::query()->where('name', $roleName)->firstOrFail()
            ->permissions()->pluck('name')->first();
        $this->assertNotNull($perm, "Le rôle {$roleName} doit porter au moins une permission.");

        return $perm;
    }

    /** La délégation confère la permission au délégataire, la révocation la retire. */
    public function test_delegation_confers_then_revokes(): void
    {
        $perm = $this->rolePermission('controleur-financier');
        $delegator = $this->user();
        $delegator->assignRole('controleur-financier');
        $delegate = $this->user();

        $eff = app(EffectiveAuthorityService::class);
        $svc = app(DelegationService::class);

        $this->assertFalse($eff->can($delegate, $perm));

        $delegation = $svc->grant($delegator, $delegate, 'controleur-financier', ['permissions' => [$perm]]);
        $this->assertTrue($svc->hasDelegatedPermission($delegate, $perm));
        $this->assertTrue($eff->can($delegate, $perm));

        $svc->revoke($delegation, 'Fin de mission');
        $this->assertFalse($eff->can($delegate, $perm));
    }

    /** On ne délègue que ce que l'on détient. */
    public function test_cannot_delegate_what_you_do_not_hold(): void
    {
        $notHolder = $this->user(); // aucun rôle
        $delegate = $this->user();

        $this->expectException(ValidationException::class);
        app(DelegationService::class)->grant($notHolder, $delegate, 'controleur-financier');
    }

    /** Une délégation ne prend jamais effet dans le passé. */
    public function test_delegation_is_not_retroactive(): void
    {
        $delegator = $this->user();
        $delegator->assignRole('controleur-financier');
        $delegate = $this->user();

        $this->expectException(ValidationException::class);
        app(DelegationService::class)->grant($delegator, $delegate, 'controleur-financier', [
            'start_at' => now()->subDay()->toDateString(),
        ]);
    }

    /** L'intérim confère les permissions du rôle le temps de la mission, la fin les retire. */
    public function test_acting_assignment_confers_role_permissions(): void
    {
        $perm = $this->rolePermission('controleur-financier');
        $user = $this->user();

        $eff = app(EffectiveAuthorityService::class);
        $svc = app(ActingAssignmentService::class);

        $this->assertFalse($eff->can($user, $perm));

        $acting = $svc->appoint($user, 'interim', ['role_name' => 'controleur-financier']);
        $this->assertContains('controleur-financier', $eff->effectiveRoles($user));
        $this->assertTrue($eff->can($user, $perm));

        $svc->end($acting);
        $this->assertFalse($eff->can($user, $perm));
    }
}
