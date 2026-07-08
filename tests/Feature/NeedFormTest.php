<?php

namespace Tests\Feature;

use App\Livewire\Besoins\Form;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Refonte « Nouvelle expression de besoin » — assistant multi-étapes (Besoins\Form).
 */
class NeedFormTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Exercise $exercise;

    private string $versionId;

    private string $xafId;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->exercise = Exercise::current();
        $this->versionId = Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id;
        $this->xafId = Currency::query()->where('code', 'XAF')->firstOrFail()->id;
        $this->actingAs($this->admin);
    }

    private function line(bool $pap): BudgetLine
    {
        return BudgetLine::query()
            ->where('budget_version_id', $this->versionId)
            ->where('currency_id', $this->xafId)
            ->when($pap, fn ($q) => $q->whereNotNull('pap_item_id'), fn ($q) => $q->whereNull('pap_item_id'))
            ->firstOrFail();
    }

    private function orgUnit(): OrganizationUnit
    {
        return OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
    }

    /** La page de création s'affiche pour un utilisateur habilité. */
    public function test_create_page_renders(): void
    {
        $this->get(route('depense.besoins.create'))
            ->assertOk()
            ->assertSee('Nouvelle expression de besoin')
            ->assertSee('Informations générales');
    }

    /** Sans la permission needs.create, la page de création est refusée. */
    public function test_create_requires_permission(): void
    {
        $comptable = User::query()->create([
            'username' => 'comptable.form', 'email' => 'comptable.form@ceeac.int',
            'display_name' => 'Comptable', 'password' => bcrypt('secret'), 'status' => 'active', 'email_verified_at' => now(),
        ]);
        $comptable->assignRole('comptable');

        $this->actingAs($comptable)->get(route('depense.besoins.create'))->assertForbidden();
    }

    /** Enregistrer un brouillon crée le besoin en statut draft avec les champs d'en-tête. */
    public function test_save_draft_creates_need(): void
    {
        Livewire::test(Form::class)
            ->set('subject', 'Besoin refonte')
            ->set('organization_unit_id', $this->orgUnit()->id)
            ->set('budget_line_id', $this->line(true)->id)
            ->set('priority', 'high')
            ->set('lines.0.description', 'Poste A')
            ->set('lines.0.quantity', '2')
            ->set('lines.0.unit_price', '15000')
            ->call('saveDraft')
            ->assertHasNoErrors();

        $need = Need::query()->where('subject', 'Besoin refonte')->firstOrFail();
        $this->assertSame('draft', $need->status);
        $this->assertSame('high', $need->priority);
        $this->assertEqualsWithDelta(30000, (float) $need->estimated_amount, 0.01);
    }

    /** « Enregistrer et continuer » enregistre le brouillon et avance d'une étape. */
    public function test_save_and_continue_advances(): void
    {
        Livewire::test(Form::class)
            ->set('subject', 'Continu')
            ->set('organization_unit_id', $this->orgUnit()->id)
            ->assertSet('step', 1)
            ->call('saveAndContinue')
            ->assertHasNoErrors()
            ->assertSet('step', 2);

        $this->assertDatabaseHas('needs', ['subject' => 'Continu', 'status' => 'draft']);
    }

    /** Le montant total est calculé et affiché en temps réel. */
    public function test_total_is_computed_live(): void
    {
        Livewire::test(Form::class)
            ->set('lines.0.quantity', '2')
            ->set('lines.0.unit_price', '1500')
            ->assertSee('3 000'); // 2 × 1 500 dans le récapitulatif
    }

    /** La soumission exige les champs obligatoires (au moins une ligne). */
    public function test_submit_requires_valid_lines(): void
    {
        Livewire::test(Form::class)
            ->set('subject', 'Incomplet')
            ->set('organization_unit_id', $this->orgUnit()->id)
            ->set('budget_line_id', $this->line(true)->id)
            ->set('lines.0.description', '')
            ->set('lines.0.unit_price', '')
            ->call('submitForValidation')
            ->assertHasErrors('lines.0.description');
    }

    /** Un besoin hors-PAP exige une justification spécifique à la soumission. */
    public function test_off_pap_requires_justification(): void
    {
        Livewire::test(Form::class)
            ->set('subject', 'Hors PAP')
            ->set('organization_unit_id', $this->orgUnit()->id)
            ->set('budget_line_id', $this->line(false)->id) // ligne hors-PAP
            ->set('lines.0.description', 'Poste')
            ->set('lines.0.quantity', '1')
            ->set('lines.0.unit_price', '1000')
            ->call('submitForValidation')
            ->assertHasErrors('justification');
    }

    /** Une soumission complète crée le besoin, le soumet et redirige vers la fiche. */
    public function test_full_submit_creates_and_submits(): void
    {
        Livewire::test(Form::class)
            ->set('subject', 'Besoin complet')
            ->set('organization_unit_id', $this->orgUnit()->id)
            ->set('budget_line_id', $this->line(true)->id) // PAP → pas de justification requise
            ->set('lines.0.description', 'Poste')
            ->set('lines.0.quantity', '3')
            ->set('lines.0.unit_price', '10000')
            ->call('submitForValidation')
            ->assertHasNoErrors();

        $need = Need::query()->where('subject', 'Besoin complet')->firstOrFail();
        $this->assertSame('submitted', $need->status);
    }

    /** L'édition charge un brouillon existant. */
    public function test_edit_loads_existing_draft(): void
    {
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-FORM-'.(++$this->seq),
            'organization_unit_id' => $this->orgUnit()->id,
            'budget_line_id' => $this->line(true)->id,
            'subject' => 'À éditer',
            'need_type' => 'services',
            'currency_id' => $this->xafId,
            'lines' => [['item_type' => 'services', 'description' => 'L', 'quantity' => 1, 'unit_price' => 5000, 'estimated_amount' => 0]],
        ], $this->admin->id);

        Livewire::test(Form::class, ['need' => $need])
            ->assertSet('editingId', $need->id)
            ->assertSet('subject', 'À éditer');
    }

    /** Un besoin hors périmètre n'est pas éditable (anti-IDOR). */
    public function test_edit_out_of_scope_is_forbidden(): void
    {
        $units = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->orderBy('code')->take(2)->get();
        $needB = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-FORM-'.(++$this->seq),
            'organization_unit_id' => $units[1]->id,
            'budget_line_id' => $this->line(true)->id,
            'subject' => 'Autre périmètre',
            'need_type' => 'goods',
            'currency_id' => $this->xafId,
            'lines' => [['item_type' => 'goods', 'description' => 'x', 'quantity' => 1, 'unit_price' => 1000, 'estimated_amount' => 0]],
        ], $this->admin->id);

        $agent = User::query()->create([
            'username' => 'agent.form', 'email' => 'agent.form@ceeac.int',
            'display_name' => 'Agent', 'password' => bcrypt('secret'), 'status' => 'active', 'email_verified_at' => now(),
        ]);
        $agent->assignRole('initiateur');
        $agent->assignments()->create(['organization_unit_id' => $units[0]->id, 'start_date' => now()->toDateString(), 'is_primary' => true, 'status' => 'active']);

        $this->actingAs($agent)->get(route('depense.besoins.edit', $needB))->assertNotFound();
    }

    /** La duplication pré-remplit le formulaire à partir d'un besoin existant. */
    public function test_duplicate_prefills_form(): void
    {
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-FORM-'.(++$this->seq),
            'organization_unit_id' => $this->orgUnit()->id,
            'budget_line_id' => $this->line(true)->id,
            'subject' => 'Modèle à dupliquer',
            'need_type' => 'goods',
            'currency_id' => $this->xafId,
            'lines' => [['item_type' => 'goods', 'description' => 'x', 'quantity' => 1, 'unit_price' => 1000, 'estimated_amount' => 0]],
        ], $this->admin->id);

        Livewire::withQueryParams(['duplicate' => $need->id])
            ->test(Form::class)
            ->assertSet('editingId', null)
            ->assertSet('subject', 'Modèle à dupliquer (copie)');
    }
}
