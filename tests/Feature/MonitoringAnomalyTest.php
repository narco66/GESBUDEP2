<?php

namespace Tests\Feature;

use App\Livewire\Monitoring\AnomaliesIndex;
use App\Models\Anomaly;
use App\Models\Exercise;
use App\Models\ReconciliationDifference;
use App\Models\User;
use App\Notifications\AnomalyDecisionNotification;
use App\Services\Monitoring\AlertService;
use App\Services\Monitoring\AnomalyDetectionService;
use App\Services\Monitoring\AnomalyService;
use App\Services\Monitoring\CorrectiveActionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Module « Anomalies » — Lot 6 : détection (escalade des écarts), cycle de vie, alertes, plans, notifs, écran.
 */
class MonitoringAnomalyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    private function difference(string $severity = 'high'): ReconciliationDifference
    {
        return ReconciliationDifference::query()->create([
            'reference' => 'ECR-2026-'.random_int(1000, 9999),
            'reconciliation_type' => 'order_payment', 'difference_kind' => 'over_amount',
            'expected_amount' => 100, 'observed_amount' => 200, 'difference_amount' => -100,
            'severity' => $severity, 'status' => 'detected', 'description' => 'Double paiement potentiel',
            'exercise_id' => Exercise::current()?->id, 'detected_at' => now(),
        ]);
    }

    /** La détection escalade un écart significatif en anomalie liée, de façon idempotente. */
    public function test_detection_escalates_difference_to_anomaly(): void
    {
        $diff = $this->difference('critical');

        $created = app(AnomalyDetectionService::class)->scan(Exercise::current(), $this->admin->id);
        $this->assertSame(1, $created);

        $anomaly = Anomaly::query()->where('entity_type', 'ReconciliationDifference')->where('entity_id', $diff->id)->firstOrFail();
        $this->assertSame('financial', $anomaly->category);
        $this->assertSame('critical', $anomaly->severity);
        $this->assertSame($anomaly->id, $diff->fresh()->anomaly_id);

        // Idempotence : un second scan ne crée pas de doublon.
        $this->assertSame(0, app(AnomalyDetectionService::class)->scan(Exercise::current(), $this->admin->id));
    }

    /** Le cycle de vie d'une anomalie est journalisé et notifie l'affecté. */
    public function test_anomaly_lifecycle_and_notification(): void
    {
        Notification::fake();
        $service = app(AnomalyService::class);
        $anomaly = $service->open([
            'category' => 'financial', 'severity' => 'high', 'title' => 'Test cycle', 'source' => 'manual',
        ], $this->admin->id);

        $service->assign($anomaly, $this->admin->id, $this->admin->id);
        Notification::assertSentTo($this->admin, AnomalyDecisionNotification::class);

        $service->validate($anomaly->refresh(), $this->admin->id);
        $service->close($anomaly->refresh(), $this->admin->id, 'Corrigé');

        $anomaly->refresh();
        $this->assertSame('closed', $anomaly->status);
        $this->assertGreaterThanOrEqual(3, $anomaly->actions()->count()); // open + assign + validate + close
    }

    /** Le service d'alerte lève des alertes idempotentes et gère l'acquittement. */
    public function test_alert_raise_and_acknowledge(): void
    {
        $service = app(AlertService::class);
        $alert = $service->raise(['type' => 'budget_overrun', 'level' => 'critical', 'title' => 'Dépassement']);
        $same = $service->raise(['type' => 'budget_overrun', 'level' => 'critical', 'title' => 'Dépassement']);

        $this->assertSame($alert->id, $same->id); // idempotent
        $service->acknowledge($alert, $this->admin->id);
        $this->assertSame('acknowledged', $alert->fresh()->status);
    }

    /** Un plan d'action issu d'une anomalie agrège l'avancement de ses actions. */
    public function test_action_plan_progress(): void
    {
        $service = app(CorrectiveActionService::class);
        $anomaly = app(AnomalyService::class)->open(['category' => 'data', 'title' => 'Origine', 'source' => 'manual'], $this->admin->id);

        $plan = $service->createPlan(['title' => 'Corriger'], $anomaly, $this->admin->id);
        $this->assertSame('anomaly', $plan->origin);
        $this->assertSame($anomaly->id, $plan->source_id);

        $service->addAction($plan, ['title' => 'Étape 1', 'progress' => 50]);
        $service->addAction($plan, ['title' => 'Étape 2', 'progress' => 100]);

        $this->assertSame(75, $plan->fresh()->progress);   // moyenne 50/100
        $this->assertSame('in_progress', $plan->fresh()->status);
    }

    /** L'écran consolidé se rend et le bouton « Détecter » fonctionne. */
    public function test_screen_detect(): void
    {
        $this->difference('high');

        Livewire::actingAs($this->admin)
            ->test(AnomaliesIndex::class)
            ->assertOk()
            ->call('detect')
            ->assertHasNoErrors();

        $this->assertGreaterThan(0, Anomaly::query()->count());
    }
}
