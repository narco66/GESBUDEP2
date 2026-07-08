<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Anomaly;
use App\Models\AnomalyAction;
use App\Models\AuditLog;
use App\Models\CorrectiveAction;
use App\Models\CorrectiveActionPlan;
use App\Models\OrganizationUnit;
use App\Models\ReconciliationDifference;
use App\Models\User;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Module « Suivi, Rapprochement & Reporting » — Lot 1 (fondations) : permissions, tables/modèles
 * anomalies/écarts/alertes/plans, immuabilité des enregistrements soldés, périmètre anti-IDOR, audit.
 */
class MonitoringFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /** Les permissions du module sont créées et affectées aux bons rôles. */
    public function test_permissions_seeded_and_assigned(): void
    {
        $auditeur = User::query()->where('username', 'auditeur')->firstOrFail();
        $this->assertTrue($auditeur->can('monitoring.view'));
        $this->assertTrue($auditeur->can('anomaly.view'));
        $this->assertTrue($auditeur->can('reconciliation.view'));

        $comptable = User::query()->where('username', 'comptable')->firstOrFail();
        $this->assertTrue($comptable->can('reconciliation.create'));
        $this->assertTrue($comptable->can('reconciliation.validate'));

        $cf = User::query()->where('username', 'controleur.financier')->firstOrFail();
        $this->assertTrue($cf->can('anomaly.resolve'));
        $this->assertTrue($cf->can('action-plan.manage'));

        // Un rôle non habilité ne reçoit pas la permission.
        $this->assertFalse(User::query()->where('username', 'initiateur')->firstOrFail()->can('monitoring.view'));
    }

    /** Une anomalie clôturée est immuable (suppression interdite). */
    public function test_closed_anomaly_is_immutable(): void
    {
        $admin = User::query()->where('username', 'nodoua')->firstOrFail();

        $anomaly = Anomaly::query()->create([
            'reference' => 'ANO-2026-0001', 'category' => 'financial', 'severity' => 'high',
            'status' => 'detected', 'title' => 'Écart de cumul', 'source' => 'auto',
            'detected_by' => $admin->id, 'detected_at' => now(),
        ]);

        AnomalyAction::query()->create([
            'anomaly_id' => $anomaly->id, 'action' => 'close', 'from_status' => 'corrected',
            'to_status' => 'closed', 'performed_by' => $admin->id, 'performed_at' => now(),
        ]);
        $anomaly->update(['status' => 'closed', 'closed_by' => $admin->id, 'closed_at' => now()]);

        $this->expectException(\RuntimeException::class);
        $anomaly->delete();
    }

    /** Un écart régularisé est immuable ; création d'écart et d'alerte fonctionnelles. */
    public function test_difference_and_alert(): void
    {
        $diff = ReconciliationDifference::query()->create([
            'reference' => 'ECR-2026-0001', 'reconciliation_type' => 'order_payment',
            'difference_kind' => 'amount_gap', 'expected_amount' => 1000, 'observed_amount' => 900,
            'difference_amount' => 100, 'severity' => 'medium', 'status' => 'regularized',
            'description' => 'Paiement partiel', 'detected_at' => now(),
        ]);
        $this->assertSame('order_payment', $diff->typeEnum()?->value);

        $this->expectException(\RuntimeException::class);
        $diff->delete();
    }

    /** Un plan d'action correctif regroupe des actions ; l'alerte est requêtable. */
    public function test_action_plan_and_alert_creation(): void
    {
        Alert::query()->create([
            'reference' => 'ALT-2026-0001', 'type' => 'budget_overrun', 'level' => 'critical',
            'title' => 'Dépassement budgétaire', 'status' => 'open', 'raised_at' => now(),
        ]);
        $this->assertSame(1, Alert::query()->where('status', 'open')->count());

        $plan = CorrectiveActionPlan::query()->create([
            'reference' => 'PAC-2026-0001', 'title' => 'Régulariser les écarts', 'origin' => 'difference',
            'priority' => 'high', 'status' => 'to_plan', 'progress' => 0,
        ]);
        CorrectiveAction::query()->create([
            'plan_id' => $plan->id, 'title' => 'Rapprocher le relevé', 'status' => 'planned', 'progress' => 0,
        ]);

        $this->assertSame(1, $plan->actions()->count());
        $this->assertTrue($plan->isOpen());
    }

    /** Le périmètre (anti-IDOR) restreint un utilisateur non global à son unité + les transversaux. */
    public function test_monitoring_scope_respects_perimeter(): void
    {
        $scope = app(OrganizationScopeService::class);
        $gestionnaire = User::query()->where('username', 'gestionnaire.credits')->firstOrFail();
        $ownUnitId = $scope->organizationUnitIdsFor($gestionnaire)[0] ?? null;
        $this->assertNotNull($ownUnitId, 'Le gestionnaire doit être affecté à une unité.');
        $otherUnitId = OrganizationUnit::query()->whereKeyNot($ownUnitId)->value('id');

        Anomaly::query()->create(['reference' => 'ANO-2026-1001', 'category' => 'data', 'severity' => 'low', 'status' => 'detected', 'title' => 'Transversale', 'organization_unit_id' => null, 'detected_at' => now()]);
        Anomaly::query()->create(['reference' => 'ANO-2026-1002', 'category' => 'data', 'severity' => 'low', 'status' => 'detected', 'title' => 'Mon unité', 'organization_unit_id' => $ownUnitId, 'detected_at' => now()]);
        Anomaly::query()->create(['reference' => 'ANO-2026-1003', 'category' => 'data', 'severity' => 'low', 'status' => 'detected', 'title' => 'Autre unité', 'organization_unit_id' => $otherUnitId, 'detected_at' => now()]);

        $scopedRefs = $scope->scopeMonitoring(Anomaly::query(), $gestionnaire)->pluck('reference')->all();
        $this->assertContains('ANO-2026-1001', $scopedRefs);   // transversale
        $this->assertContains('ANO-2026-1002', $scopedRefs);   // propre unité
        $this->assertNotContains('ANO-2026-1003', $scopedRefs); // autre unité → masquée

        // Un rôle global voit tout.
        $admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->assertCount(3, $scope->scopeMonitoring(Anomaly::query(), $admin)->get());
    }

    /** L'observateur d'audit journalise la création d'une anomalie (hash-chain). */
    public function test_anomaly_creation_is_audited(): void
    {
        $before = AuditLog::query()->where('entity_type', 'Anomaly')->count();
        Anomaly::query()->create(['reference' => 'ANO-2026-2001', 'category' => 'workflow', 'severity' => 'medium', 'status' => 'detected', 'title' => 'Test audit', 'detected_at' => now()]);
        $this->assertGreaterThan($before, AuditLog::query()->where('entity_type', 'Anomaly')->count());
    }
}
