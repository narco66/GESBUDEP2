<?php

namespace Tests\Feature;

use App\Models\Need;
use App\Models\User;
use App\Services\Monitoring\ExpenditureChainMonitoringService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Module « Suivi » — Lot 2 : chronologie de dossier (§5.6), suivi par statut, écrans et anti-IDOR.
 */
class MonitoringDossierTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    /** La chronologie reconstruit la chaîne complète besoin → paiement pour le dossier de bout en bout. */
    public function test_dossier_timeline_builds_full_chain(): void
    {
        $need = Need::query()->has('commitments')->firstOrFail();
        $service = app(ExpenditureChainMonitoringService::class);

        $timeline = $service->dossierTimeline($need);
        $keys = collect($timeline)->pluck('key');

        $this->assertSame('need', $timeline[0]['key']);
        $this->assertSame($need->reference, $timeline[0]['reference']);
        foreach (['commitment', 'liquidation', 'payment_order', 'payment'] as $key) {
            $this->assertTrue($keys->contains($key), "La chronologie doit contenir l'étape {$key}.");
        }

        $summary = $service->dossierSummary($need);
        $this->assertSame(5, $summary['steps_reached']);
        $this->assertTrue($summary['has_payment']);
        $this->assertGreaterThan(0, $summary['paid']);
    }

    /** Chaque étape porte les métadonnées de suivi (date/acteur/statut/durée/pièces/anomalies/lien). */
    public function test_timeline_step_metadata(): void
    {
        $need = Need::query()->has('commitments')->firstOrFail();
        $timeline = app(ExpenditureChainMonitoringService::class)->dossierTimeline($need);

        $commitmentStep = collect($timeline)->firstWhere('key', 'commitment');
        $this->assertArrayHasKey('duration_days', $commitmentStep);
        $this->assertArrayHasKey('documents_count', $commitmentStep);
        $this->assertArrayHasKey('anomalies_count', $commitmentStep);
        $this->assertSame('depense.engagements.show', $commitmentStep['route'][0]);
        $this->assertNotNull($commitmentStep['status_label']);
    }

    /** Le suivi par statut agrège chaque étape de la chaîne. */
    public function test_pipeline_by_status(): void
    {
        $pipeline = app(ExpenditureChainMonitoringService::class)->pipelineByStatus(null);

        $this->assertArrayHasKey('need', $pipeline);
        $this->assertArrayHasKey('payment', $pipeline);
        $this->assertSame(Need::query()->count(), array_sum($pipeline['need']));
    }

    /** L'écran liste et la fiche chronologie se rendent pour un utilisateur habilité. */
    public function test_screens_render(): void
    {
        $need = Need::query()->has('commitments')->firstOrFail();

        $this->actingAs($this->admin)->get(route('suivi.dossiers'))->assertOk()->assertSee('Suivi des dossiers');
        $this->actingAs($this->admin)->get(route('suivi.dossiers.show', $need))->assertOk()->assertSee($need->reference);
    }

    /** Anti-IDOR : un dossier hors périmètre est inaccessible (403), un dossier du périmètre est visible. */
    public function test_perimeter_enforced(): void
    {
        $gestionnaire = User::query()->where('username', 'gestionnaire.credits')->firstOrFail();
        $scope = app(OrganizationScopeService::class);

        $scopedIds = $scope->scopeNeeds(Need::query(), $gestionnaire)->pluck('id');
        $this->assertLessThanOrEqual(Need::query()->count(), $scopedIds->count());

        // Un dossier du périmètre est accessible.
        if ($inScope = Need::query()->whereKey($scopedIds)->first()) {
            $this->actingAs($gestionnaire)->get(route('suivi.dossiers.show', $inScope))->assertOk();
        }

        // Un dossier hors périmètre est refusé (403) — cœur de l'anti-IDOR.
        $outScope = Need::query()->when($scopedIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $scopedIds))->first();
        $this->assertNotNull($outScope, 'Le jeu de test doit comporter un dossier hors périmètre.');
        $this->actingAs($gestionnaire)->get(route('suivi.dossiers.show', $outScope))->assertForbidden();
    }
}
