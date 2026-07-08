<?php

namespace Tests\Feature;

use App\Livewire\Besoins\Index;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Expenditure\NeedService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Non-régression Lot 1 « État de Besoins » — Sécurité & fondations données :
 *   - périmètre organisationnel appliqué aux accès par id (anti-IDOR horizontal) ;
 *   - jalons du cycle de vie peuplés (submitted_at / approved_at / validated_by / current_step) ;
 *   - suppression logique des lignes de besoin (conservation de l'historique) ;
 *   - présence des colonnes de conformité (migration additive appliquée).
 */
class NeedConformityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $scoped;

    private Exercise $exercise;

    private OrganizationUnit $orgA;

    private OrganizationUnit $orgB;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->exercise = Exercise::current();

        $units = OrganizationUnit::query()
            ->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))
            ->orderBy('code')
            ->take(2)
            ->get();
        $this->orgA = $units[0];
        $this->orgB = $units[1];

        // Utilisateur opérationnel NON global (rôle initiateur) rattaché uniquement à orgA.
        $this->scoped = User::query()->create([
            'username' => 'agent.a',
            'email' => 'agent.a@ceeac.int',
            'display_name' => 'Agent Périmètre A',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $this->scoped->assignRole('initiateur');
        $this->scoped->assignments()->create([
            'organization_unit_id' => $this->orgA->id,
            'start_date' => now()->toDateString(),
            'is_primary' => true,
            'status' => 'active',
        ]);
    }

    private function draftNeed(OrganizationUnit $org, ?string $requesterId = null): Need
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')
            ->firstOrFail();

        return app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-CONF-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin conformité',
            'need_type' => 'services',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => 1_000_000, 'estimated_amount' => 1_000_000]],
        ], $requesterId ?? $this->admin->id);
    }

    /** Le périmètre exclut un besoin hors zone : la résolution scopée le rend introuvable. */
    public function test_scope_hides_out_of_perimeter_need(): void
    {
        $needA = $this->draftNeed($this->orgA);
        $needB = $this->draftNeed($this->orgB);

        $scope = app(OrganizationScopeService::class);
        $query = fn () => $scope->scopeNeeds(Need::query(), $this->scoped);

        $this->assertNotNull($query()->find($needA->id), 'Le besoin de son périmètre reste accessible.');
        $this->assertNull($query()->find($needB->id), 'Un besoin hors périmètre ne doit pas être résolu.');
    }

    /** Anti-IDOR : soumettre un besoin hors périmètre ne le modifie pas (404 silencieux côté action). */
    public function test_submit_of_out_of_scope_need_does_not_mutate_it(): void
    {
        $needB = $this->draftNeed($this->orgB);

        $this->actingAs($this->scoped);
        try {
            Livewire::test(Index::class)->call('submit', $needB->id);
        } catch (\Throwable) {
            // findOrFail scopé → ModelNotFoundException (404) : comportement attendu.
        }

        $this->assertSame('draft', $needB->fresh()->status, 'Le besoin hors périmètre ne doit pas changer de statut.');
    }

    /** Contrôle positif : dans son périmètre, l'initiateur soumet bien son propre besoin. */
    public function test_submit_within_scope_succeeds(): void
    {
        $needA = $this->draftNeed($this->orgA, $this->scoped->id);

        $this->actingAs($this->scoped);
        Livewire::test(Index::class)->call('submit', $needA->id);

        $this->assertSame('submitted', $needA->fresh()->status);
    }

    /** La soumission horodate submitted_at et positionne l'étape courante. */
    public function test_submit_stamps_lifecycle_columns(): void
    {
        $need = $this->draftNeed($this->orgA);
        app(NeedService::class)->submit($need->fresh());

        $fresh = $need->fresh();
        $this->assertNotNull($fresh->submitted_at);
        $this->assertSame('submitted', $fresh->current_step);
    }

    /** L'approbation trace le valideur, l'horodatage et l'étape courante (valideur ≠ demandeur). */
    public function test_approve_stamps_validation_metadata(): void
    {
        $checker = User::query()->where('username', 'cfinancier')->firstOrFail();
        $need = $this->draftNeed($this->orgA); // demandeur = admin
        app(NeedService::class)->submit($need->fresh());

        $this->actingAs($checker);
        app(NeedService::class)->approve($need->fresh(), $checker->id);

        $fresh = $need->fresh();
        $this->assertNotNull($fresh->approved_at);
        $this->assertSame($checker->id, $fresh->validated_by);
        $this->assertSame('approved', $fresh->current_step);
        $this->assertSame($checker->id, $fresh->validatedBy->id);
    }

    /** Les lignes de besoin sont supprimées logiquement (historique conservé). */
    public function test_need_lines_are_soft_deleted(): void
    {
        $need = $this->draftNeed($this->orgA);
        $line = $need->lines()->firstOrFail();

        $line->delete();

        $this->assertSoftDeleted($line);
        $this->assertSame(0, $need->lines()->count(), 'La ligne supprimée n\'apparaît plus par défaut.');
        $this->assertSame(1, $need->lines()->withTrashed()->count(), 'La ligne reste conservée en base.');
    }

    /** La migration additive a bien ajouté les colonnes de conformité. */
    public function test_conformity_columns_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('needs', [
            'submitted_at', 'approved_at', 'validated_by', 'current_step', 'version',
        ]));
        $this->assertTrue(Schema::hasColumn('need_lines', 'deleted_at'));
    }
}
