<?php

namespace Tests\Feature;

use App\Livewire\Monitoring\RiskDashboard;
use App\Models\Anomaly;
use App\Models\Exercise;
use App\Models\ReconciliationDifference;
use App\Models\User;
use App\Services\Monitoring\RiskDashboardService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Module « Tableaux de bord » — Lot 7 : tableau de bord des risques (§28.6) — agrégation et écran.
 */
class MonitoringRiskDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    /** L'aperçu agrège anomalies, écarts, alertes, dossiers bloqués et dépassements. */
    public function test_overview_aggregates_risks(): void
    {
        Anomaly::query()->create(['reference' => 'ANO-2026-7001', 'category' => 'financial', 'severity' => 'critical', 'status' => 'detected', 'title' => 'Critique', 'detected_at' => now()]);
        ReconciliationDifference::query()->create(['reference' => 'ECR-2026-7001', 'reconciliation_type' => 'order_payment', 'difference_kind' => 'over_amount', 'expected_amount' => 100, 'observed_amount' => 250, 'difference_amount' => -150, 'severity' => 'critical', 'status' => 'detected', 'detected_at' => now()]);

        $overview = app(RiskDashboardService::class)->overview(Exercise::current());

        $this->assertGreaterThanOrEqual(1, $overview['anomalies_critical']);
        $this->assertGreaterThanOrEqual(1, $overview['differences_open']);
        $this->assertGreaterThanOrEqual(1, $overview['double_payments']);
        $this->assertArrayHasKey('overdue', $overview);
        $this->assertArrayHasKey('budget_overruns', $overview);
    }

    /** Les principaux risques sont triés par gravité (critique en tête). */
    public function test_top_risks_sorted_by_severity(): void
    {
        Anomaly::query()->create(['reference' => 'ANO-2026-7100', 'category' => 'data', 'severity' => 'low', 'status' => 'detected', 'title' => 'Mineure', 'detected_at' => now()->subDay()]);
        Anomaly::query()->create(['reference' => 'ANO-2026-7101', 'category' => 'financial', 'severity' => 'critical', 'status' => 'detected', 'title' => 'Majeure', 'detected_at' => now()]);

        $top = app(RiskDashboardService::class)->topRisks(Exercise::current(), 12);

        $this->assertNotEmpty($top);
        $this->assertSame('critical', $top[0]['severity']);
    }

    /** L'écran du tableau de bord des risques se rend pour un utilisateur habilité. */
    public function test_screen_renders(): void
    {
        Livewire::actingAs($this->admin)
            ->test(RiskDashboard::class)
            ->assertOk()
            ->assertSee('Tableau de bord des risques');
    }
}
