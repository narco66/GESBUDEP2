<?php

namespace Tests\Feature;

use App\Models\ThirdParty;
use App\Models\User;
use App\Services\ThirdParty\ThirdPartyRiskService;
use App\Services\ThirdParty\ThirdPartyService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 6 « Tiers » — Risques (faible → critique) & blocages (temporaire/définitif) + règle d'usage.
 */
class ThirdPartyRiskTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private ThirdParty $tp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->tp = app(ThirdPartyService::class)->create([
            'type' => 'supplier', 'legal_name' => 'Fournisseur SARL', 'email' => 'c@f.ga', 'status' => 'active',
        ], $this->manager->id);
    }

    /** L'évaluation de risque devient courante et met à jour le niveau du tiers. */
    public function test_assess_sets_current_and_level(): void
    {
        $svc = app(ThirdPartyRiskService::class);
        $svc->assess($this->tp->fresh(), ['level' => 'high', 'reason' => 'Antécédents de litige'], $this->controller->id);
        $this->assertSame('high', $this->tp->fresh()->risk_level);

        $svc->assess($this->tp->fresh(), ['level' => 'critical', 'reason' => 'Sanctions'], $this->controller->id);
        $this->assertSame('critical', $svc->currentRisk($this->tp->fresh())->level);
        $this->assertSame(1, $this->tp->fresh()->risks()->where('is_current', true)->count());
    }

    /** Un niveau de risque invalide est refusé. */
    public function test_invalid_level_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(ThirdPartyRiskService::class)->assess($this->tp->fresh(), ['level' => 'extreme', 'reason' => 'x'], $this->controller->id);
    }

    /** Le blocage motivé rend le tiers bloqué et non éligible. */
    public function test_block_sets_status(): void
    {
        $svc = app(ThirdPartyRiskService::class);

        try {
            $svc->block($this->tp->fresh(), ['reason' => ''], $this->controller->id);
            $this->fail('Le blocage sans motif aurait dû être refusé.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $svc->block($this->tp->fresh(), ['block_type' => 'temporary', 'reason' => 'Fraude suspectée', 'authority' => 'DG', 'end_date' => now()->addMonth()->toDateString()], $this->controller->id);
        $this->assertSame('blocked', $this->tp->fresh()->status);
        $this->assertTrue($svc->isBlocked($this->tp->fresh()));
        $this->assertFalse($this->tp->fresh()->isEligible());
    }

    /** Un blocage temporaire échu n'est plus actif. */
    public function test_expired_temporary_block_inactive(): void
    {
        $svc = app(ThirdPartyRiskService::class);
        $this->tp->blocks()->create([
            'block_type' => 'temporary', 'reason' => 'Contrôle', 'start_date' => now()->subMonths(2)->toDateString(),
            'end_date' => now()->subDay()->toDateString(), 'status' => 'active',
        ]);

        $this->assertFalse($svc->isBlocked($this->tp->fresh()));
    }

    /** La levée d'un blocage réactive le tiers s'il n'a plus de blocage actif. */
    public function test_lift_block_restores(): void
    {
        $svc = app(ThirdPartyRiskService::class);
        $block = $svc->block($this->tp->fresh(), ['block_type' => 'permanent', 'reason' => 'Litige'], $this->controller->id);

        $svc->liftBlock($block->fresh(), $this->manager->id, 'Litige résolu');

        $this->assertSame('lifted', $block->fresh()->status);
        $this->assertSame('active', $this->tp->fresh()->status);
        $this->assertFalse($svc->isBlocked($this->tp->fresh()));
    }

    /** Un tiers bloqué ne peut être utilisé qu'avec une dérogation formelle tracée. */
    public function test_assert_usable_blocks_without_derogation(): void
    {
        $svc = app(ThirdPartyRiskService::class);
        $svc->block($this->tp->fresh(), ['reason' => 'Suspension', 'block_type' => 'permanent'], $this->controller->id);

        // Sans dérogation → interdit.
        try {
            $svc->assertUsable($this->tp->fresh());
            $this->fail('L\'usage d\'un tiers bloqué aurait dû être refusé.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('third_party', $e->errors());
        }

        // Avec dérogation formelle tracée → autorisé.
        $svc->assertUsable($this->tp->fresh(), 'DEROG-2026-001');
        $this->assertTrue(true);
    }
}
