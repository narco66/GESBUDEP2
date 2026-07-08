<?php

namespace Tests\Feature;

use App\Models\Anomaly;
use App\Models\Exercise;
use App\Models\ReconciliationDifference;
use App\Models\User;
use App\Notifications\MonitoringCriticalNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Module « Suivi » — Lot 9 : contrôle automatique planifié (rapprochements + détection) et notification
 * des risques critiques aux responsables du contrôle.
 */
class MonitoringScanCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /** Le scan escalade les écarts critiques en anomalies et notifie les responsables. */
    public function test_scan_escalates_and_notifies(): void
    {
        ReconciliationDifference::query()->create([
            'reference' => 'ECR-2026-9001', 'reconciliation_type' => 'order_payment', 'difference_kind' => 'over_amount',
            'expected_amount' => 100, 'observed_amount' => 300, 'difference_amount' => -200,
            'severity' => 'critical', 'status' => 'detected', 'description' => 'Double paiement',
            'exercise_id' => Exercise::current()?->id, 'detected_at' => now(),
        ]);

        Notification::fake();
        $this->assertSame(0, Artisan::call('monitoring:scan'));

        // L'écart critique a été escaladé en anomalie critique.
        $this->assertTrue(Anomaly::query()->where('severity', 'critical')->whereIn('status', ['detected', 'qualified', 'assigned', 'analyzing', 'corrected', 'reopened'])->exists());

        // Les responsables du contrôle (permission anomaly.resolve) sont notifiés.
        $manager = User::query()->where('username', 'controleur.financier')->firstOrFail();
        Notification::assertSentTo($manager, MonitoringCriticalNotification::class);
    }

    /** Le scan s'exécute sans erreur et est ré-exécutable (idempotent). */
    public function test_scan_runs_and_is_repeatable(): void
    {
        $this->assertSame(0, Artisan::call('monitoring:scan'));
        $this->assertSame(0, Artisan::call('monitoring:scan'));
    }
}
