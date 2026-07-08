<?php

namespace Tests\Feature;

use App\Livewire\Tiers\Index;
use App\Livewire\Tiers\Wizard;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\ThirdParty\ThirdPartyQualificationService;
use App\Services\ThirdParty\ThirdPartyService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 8 « Tiers » — Écrans : liste (filtres + synthèse + création) et fiche à onglets (actions).
 */
class ThirdPartyScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
    }

    private function draft(): ThirdParty
    {
        return app(ThirdPartyService::class)->create([
            'type' => 'supplier', 'legal_name' => 'Écran Test SARL', 'email' => 'e@t.ga', 'status' => 'draft',
        ], $this->admin->id);
    }

    /** L'écran de liste se rend avec le bandeau de synthèse et permet la création rapide. */
    public function test_index_renders_and_creates(): void
    {
        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->assertOk()
            ->assertSee('Validés / actifs')
            ->set('legal_name', 'Nouveau Fournisseur')
            ->set('type', 'supplier')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(ThirdParty::query()->where('legal_name', 'Nouveau Fournisseur')->exists());
    }

    /** Le filtre par statut restreint la liste. */
    public function test_status_filter(): void
    {
        $draft = $this->draft();

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->set('statusFilter', 'draft')
            ->assertSee($draft->code)
            ->set('statusFilter', 'validated')
            ->assertDontSee($draft->code);
    }

    /** La fiche se rend et le contrôleur peut valider un tiers qualifié. */
    public function test_wizard_renders_and_validates(): void
    {
        $tp = $this->draft();
        $qual = app(ThirdPartyQualificationService::class);
        $qual->submit($tp->fresh(), $this->admin->id);
        $qual->qualify($tp->fresh(), $this->controller->id);

        Livewire::actingAs($this->controller)
            ->test(Wizard::class, ['tp' => $tp->fresh()])
            ->assertOk()
            ->assertSee($tp->code)
            ->call('validateTier')
            ->assertHasNoErrors();

        $this->assertSame('validated', $tp->fresh()->status);
    }
}
