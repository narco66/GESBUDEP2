<?php

namespace Tests\Feature;

use App\Models\ApprovalLimit;
use App\Models\FundingSource;
use App\Models\User;
use App\Services\Security\ApprovalLimitService;
use App\Services\Security\PositionAssignmentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Rôles/habilitations CEEAC — Lot 4 : moteur de PLAFONDS D'AUTORISATION (bande de compétence par
 * rôle/poste/personne/structure, escalade automatique vers l'autorité compétente).
 */
class ApprovalLimitTest extends TestCase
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

    /** L'échelle de grade borne l'engagement et l'escalade nomme l'autorité compétente. */
    public function test_role_ceiling_and_escalation(): void
    {
        $user = $this->user();
        $user->assignRole('expert');
        $svc = app(ApprovalLimitService::class);

        // Dans la bande de l'expert (0–5 M).
        $this->assertSame(5_000_000.0, $svc->ceilingFor($user, 'commitment'));
        $this->assertTrue($svc->allows($user, 'commitment', 3_000_000));

        // Au-dessus : refusé + escalade vers le chef de service.
        $this->assertFalse($svc->allows($user, 'commitment', 10_000_000));
        $target = $svc->escalationTargetFor($user, 'commitment', 10_000_000);
        $this->assertSame('chef-de-service', $target['ref']);

        // La plus petite autorité compétente pour 10 M est le chef de service (plafond 25 M).
        $competent = $svc->competentSubjects('commitment', 10_000_000);
        $this->assertSame('chef-de-service', $competent[0]['ref']);

        $this->expectException(ValidationException::class);
        $svc->assertWithinLimit($user, 'commitment', 10_000_000);
    }

    /** Aucun plafond configuré ⇒ aucune restriction (non bloquant par défaut). */
    public function test_permissive_when_no_limit_configured(): void
    {
        $user = $this->user();
        $user->assignRole('expert');
        $svc = app(ApprovalLimitService::class);

        // Aucun plafond « paiement » pour l'expert.
        $this->assertNull($svc->ceilingFor($user, 'payment'));
        $this->assertTrue($svc->allows($user, 'payment', 999_999_999));
        $svc->assertWithinLimit($user, 'payment', 999_999_999); // ne lève pas
        $this->assertTrue(true);
    }

    /** Plafonds personne, structure (ascendance) et source de financement. */
    public function test_user_org_and_funding_source_scoping(): void
    {
        $user = $this->user();
        // Affectation à un service : la structure porteuse d'un plafond couvre ce service (ascendance).
        app(PositionAssignmentService::class)->assign($user, 'PST-COMPTABLE', 'DPRES-ACC');
        $svc = app(ApprovalLimitService::class);

        // Plafond nominatif sur la personne.
        ApprovalLimit::query()->create([
            'subject_kind' => 'user', 'subject_ref' => (string) $user->id, 'operation' => 'liquidation',
            'currency' => 'XAF', 'min_amount' => 0, 'max_amount' => 2_000_000, 'is_active' => true,
        ]);
        $this->assertTrue($svc->allows($user, 'liquidation', 1_500_000));
        $this->assertFalse($svc->allows($user, 'liquidation', 3_000_000));

        // Plafond porté par une structure ASCENDANTE (DPRES-ACC ⊂ DPRES) : applicable au service.
        ApprovalLimit::query()->create([
            'subject_kind' => 'organization_unit', 'subject_ref' => 'DPRES', 'operation' => 'payment',
            'currency' => 'XAF', 'min_amount' => 0, 'max_amount' => 50_000_000, 'is_active' => true,
        ]);
        $this->assertSame(50_000_000.0, $svc->ceilingFor($user, 'payment'));

        // Plafond restreint à une source de financement : n'entre en compte que si la source correspond.
        $source = FundingSource::query()->firstOrFail();
        ApprovalLimit::query()->create([
            'subject_kind' => 'user', 'subject_ref' => (string) $user->id, 'operation' => 'commitment',
            'funding_source_id' => $source->id, 'currency' => 'XAF', 'min_amount' => 0, 'max_amount' => 8_000_000, 'is_active' => true,
        ]);
        $this->assertCount(1, $svc->applicableLimits($user, 'commitment', ['funding_source_id' => $source->id]));
        $this->assertCount(0, $svc->applicableLimits($user, 'commitment')); // source non précisée ⇒ exclu
    }
}
