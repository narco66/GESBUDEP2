<?php

namespace Tests\Feature;

use App\Livewire\Besoins\Impact;
use App\Models\Need;
use App\Models\User;
use App\Services\Expenditure\NeedImpactAnalysisService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Modification des besoins — Lot 3 : analyse d'impact (exposition aval, montant réductible, autorisé/
 * interdit, validations à reprendre) et écran dédié.
 */
class NeedImpactAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    /** L'analyse expose l'exposition aval et un besoin sans engagement est librement modifiable. */
    public function test_analysis_without_downstream_allows_full_revision(): void
    {
        $need = Need::query()->doesntHave('commitments')->firstOrFail();
        $analysis = app(NeedImpactAnalysisService::class)->analyze($need);

        $this->assertSame(0.0, $analysis['committed']);
        $this->assertFalse($analysis['has_commitment']);
        $this->assertEmpty($analysis['forbidden']);
        $this->assertContains('Révision complète (nouvelle version)', $analysis['allowed']);
        $this->assertSame((float) $need->estimated_amount, $analysis['reducible']);
    }

    /** Un besoin engagé restreint les modifications et borne le montant réductible. */
    public function test_analysis_with_commitment_restricts(): void
    {
        $need = Need::query()->has('commitments')->firstOrFail();
        $analysis = app(NeedImpactAnalysisService::class)->analyze($need);

        $this->assertTrue($analysis['has_commitment']);
        $this->assertNotEmpty($analysis['forbidden']);
        // Réductible = validé − engagé, plancher à 0.
        $this->assertSame(round(max(0.0, (float) $need->estimated_amount - $analysis['committed']), 4), $analysis['reducible']);
    }

    /** La classification des changements détermine les validations à reprendre. */
    public function test_change_classification_and_validation_reset(): void
    {
        $service = app(NeedImpactAnalysisService::class);

        $this->assertSame(['administrative'], $service->classifyChange(['subject', 'observations']));
        $this->assertEmpty($service->validationsToReset(['subject']));

        $this->assertContains('financial', $service->classifyChange(['estimated_amount']));
        $this->assertContains('budget_control', $service->validationsToReset(['estimated_amount']));
        $this->assertContains('pap_control', $service->validationsToReset(['pap_item_id']));
    }

    /** L'écran d'analyse d'impact se rend. */
    public function test_impact_screen_renders(): void
    {
        $need = Need::query()->firstOrFail();

        Livewire::actingAs($this->admin)
            ->test(Impact::class, ['need' => $need])
            ->assertOk()
            ->assertSee('Analyse d\'impact');
    }
}
