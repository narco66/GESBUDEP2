<?php

namespace Tests\Feature;

use App\Livewire\Monitoring\ReconciliationIndex;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\ReconciliationDifference;
use App\Models\User;
use App\Services\Monitoring\ReconciliationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Module « Rapprochement » — Lot 4 : moteur étape↔étape, persistance ciblée des écarts, idempotence, écran.
 */
class MonitoringReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    /** Un besoin validé sans engagement produit un écart « missing_downstream » persisté. */
    public function test_need_not_committed_detected_and_persisted(): void
    {
        $need = $this->uncommittedApprovedNeed();

        $gaps = app(ReconciliationService::class)->needCommitment(Exercise::current(), true);

        $this->assertNotEmpty($gaps);
        $this->assertDatabaseHas('reconciliation_differences', [
            'left_id' => $need->id,
            'reconciliation_type' => 'need_commitment',
            'difference_kind' => 'missing_downstream',
            'status' => 'detected',
        ]);
        $diff = ReconciliationDifference::query()->where('left_id', $need->id)->firstOrFail();
        $this->assertStringStartsWith('ECR-', $diff->reference);
        $this->assertSame((float) $need->estimated_amount, (float) $diff->expected_amount);
    }

    /** Le ré-lancement ne duplique pas un écart déjà ouvert (idempotence). */
    public function test_reconciliation_is_idempotent(): void
    {
        $need = $this->uncommittedApprovedNeed();
        $service = app(ReconciliationService::class);

        $service->needCommitment(Exercise::current(), true);
        $countAfterFirst = ReconciliationDifference::query()->where('left_id', $need->id)->count();

        $service->needCommitment(Exercise::current(), true);
        $countAfterSecond = ReconciliationDifference::query()->where('left_id', $need->id)->count();

        $this->assertSame(1, $countAfterFirst);
        $this->assertSame(1, $countAfterSecond);
    }

    /** runAll exécute les quatre rapprochements et retourne les compteurs par type. */
    public function test_run_all_returns_counts(): void
    {
        $counts = app(ReconciliationService::class)->runAll(Exercise::current());

        foreach (['need_commitment', 'commitment_liquidation', 'liquidation_order', 'order_payment'] as $key) {
            $this->assertArrayHasKey($key, $counts);
        }
    }

    /** L'écran liste les écarts et le bouton « Lancer » persiste les nouveaux écarts. */
    public function test_screen_run_action(): void
    {
        $this->uncommittedApprovedNeed();

        Livewire::actingAs($this->admin)
            ->test(ReconciliationIndex::class)
            ->assertOk()
            ->call('run')
            ->assertHasNoErrors();

        $this->assertGreaterThan(0, ReconciliationDifference::query()->count());
    }

    /** Crée un besoin approuvé sans engagement (dossier bloqué au stade besoin). */
    private function uncommittedApprovedNeed(): Need
    {
        $template = Need::query()->firstOrFail();
        $need = $template->replicate();
        $need->reference = 'EB-RECON-TEST-'.uniqid();
        $need->status = 'approved';
        $need->estimated_amount = 1000;
        $need->save();

        return $need;
    }
}
