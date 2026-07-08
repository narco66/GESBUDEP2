<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\Indicator;
use App\Models\IndicatorTarget;
use App\Models\IndicatorValue;
use App\Models\User;
use App\Services\Monitoring\BudgetMonitoringService;
use App\Services\Monitoring\DelayMonitoringService;
use App\Services\Monitoring\PapMonitoringService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Module « Suivi » — Lot 3 : situation budgétaire (restes/taux §6), PAP & taux de réalisation (§7),
 * délais (§8) et écran consolidé.
 */
class MonitoringBudgetPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /** La situation budgétaire expose restes et taux cohérents entre étapes. */
    public function test_budget_situation_restes_and_rates(): void
    {
        $situation = app(BudgetMonitoringService::class)->situation(Exercise::current());

        foreach (['revised', 'engaged', 'liquidated', 'ordered', 'paid', 'reste_a_engager', 'reste_a_liquider', 'reste_a_ordonnancer', 'reste_a_payer', 'taux_engagement', 'taux_paiement'] as $key) {
            $this->assertArrayHasKey($key, $situation);
        }

        // Cohérence des restes (chaque reste = étape amont − étape aval, planché à 0).
        $this->assertSame(max(0.0, $situation['revised'] - $situation['engaged']), $situation['reste_a_engager']);
        $this->assertSame(max(0.0, $situation['engaged'] - $situation['liquidated']), $situation['reste_a_liquider']);
        $this->assertGreaterThanOrEqual(0, $situation['taux_engagement']);
    }

    /** La cible d'indicateur rend le taux de réalisation calculable (physique). */
    public function test_indicator_target_enables_achievement_rate(): void
    {
        $exercise = Exercise::current();
        $indicator = Indicator::query()->firstOrFail();

        IndicatorTarget::query()->create([
            'indicator_id' => $indicator->id, 'exercise_id' => $exercise?->id,
            'period_label' => 'Cible annuelle', 'target_value' => 100,
        ]);
        IndicatorValue::query()->create([
            'indicator_id' => $indicator->id, 'exercise_id' => $exercise?->id,
            'actual_value' => 75, 'recorded_at' => now(),
        ]);

        $overview = collect(app(PapMonitoringService::class)->indicatorsOverview($exercise))
            ->firstWhere('id', $indicator->id);

        $this->assertSame(100.0, $overview['target']);
        $this->assertSame(75.0, $overview['actual']);
        $this->assertSame(75.0, $overview['rate']);   // 75 / 100 * 100
        $this->assertTrue($overview['has_target']);
    }

    /** Un indicateur à cible non renseigné est signalé comme incohérence. */
    public function test_pap_incoherence_indicator_not_filled(): void
    {
        $exercise = Exercise::current();
        $indicator = Indicator::query()->firstOrFail();
        IndicatorTarget::query()->create([
            'indicator_id' => $indicator->id, 'exercise_id' => $exercise?->id,
            'period_label' => 'Cible annuelle', 'target_value' => 50,
        ]);
        // Pas de IndicatorValue → indicateur non renseigné.

        $issues = collect(app(PapMonitoringService::class)->incoherences($exercise));
        $this->assertTrue($issues->contains('type', 'indicator_not_filled'));
    }

    /** Les délais moyens et les dépassements sont structurés par étape. */
    public function test_delays_structure(): void
    {
        $delays = app(DelayMonitoringService::class)->averageDelays(Exercise::current()?->id);
        foreach (['need_validation', 'commitment', 'liquidation', 'ordonnancement', 'payment', 'chain_total'] as $key) {
            $this->assertArrayHasKey($key, $delays);
            $this->assertArrayHasKey('avg_days', $delays[$key]);
            $this->assertArrayHasKey('count', $delays[$key]);
        }

        $overdue = app(DelayMonitoringService::class)->overdue(30);
        $this->assertArrayHasKey('needs_pending', $overdue);
    }

    /** L'écran consolidé se rend pour un utilisateur habilité. */
    public function test_screen_renders(): void
    {
        $admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->actingAs($admin)->get(route('suivi.budget'))->assertOk()->assertSee('Suivi budgétaire');
    }
}
