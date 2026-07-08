<?php

namespace Tests\Feature;

use App\Enums\CommitmentStatus;
use App\Livewire\Engagements\Index as EngagementsIndex;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 1 « Engagement » — Sécurité (anti-IDOR), immuabilité de l'engagement visé,
 * fondations de données (colonnes + peuplement).
 */
class CommitmentConformityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $checker;

    private OrganizationUnit $orgA;

    private OrganizationUnit $orgB;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->checker = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->exercise = Exercise::current();

        $units = OrganizationUnit::query()
            ->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))
            ->orderBy('code')->take(2)->get();
        $this->orgA = $units[0];
        $this->orgB = $units[1];

        $this->actingAs($this->admin);
    }

    private function budgetLine(): BudgetLine
    {
        return BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
    }

    private function approvedNeed(OrganizationUnit $org, float $amount = 50_000_000): Need
    {
        $line = $this->budgetLine();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-ENG-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin engagement '.$this->seq,
            'need_type' => 'services',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'Prestation', 'quantity' => 1, 'unit_price' => $amount, 'estimated_amount' => $amount]],
        ], $this->admin->id);

        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->checker);
        app(NeedService::class)->approve($need->fresh(), $this->checker->id);
        $this->actingAs($this->admin);

        return $need->fresh();
    }

    private function draftCommitment(OrganizationUnit $org): Commitment
    {
        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();

        return app(CommitmentService::class)->createFromNeed($this->approvedNeed($org), $tp->id, $this->admin->id);
    }

    private function approvedCommitment(OrganizationUnit $org): Commitment
    {
        $service = app(CommitmentService::class);
        $commitment = $this->draftCommitment($org);
        $service->reserveAll($commitment->fresh(), $this->admin->id);

        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id,
            'third_party_id' => $commitment->third_party_id,
            'reference' => 'CTR-ENG-'.$this->seq,
            'title' => 'Contrat engagement',
            'amount' => $commitment->total_amount,
            'start_date' => now()->toDateString(),
            'created_by' => $this->admin->id,
            'status' => 'active',
        ]);

        $service->recordLegal($commitment->fresh(), $contract->id, $this->admin->id);
        $service->recordAccounting($commitment->fresh(), $this->admin->id);

        $this->actingAs($this->checker);
        $service->approve($commitment->fresh(), $this->checker->id);
        $this->actingAs($this->admin);

        return $commitment->fresh();
    }

    private function scopedManager(OrganizationUnit $org): User
    {
        $u = User::query()->create([
            'username' => 'gest.'.(++$this->seq), 'email' => 'gest.'.$this->seq.'@ceeac.int',
            'display_name' => 'Gestionnaire', 'password' => bcrypt('secret'), 'status' => 'active', 'email_verified_at' => now(),
        ]);
        $u->assignRole('gestionnaire_credits');
        $u->assignments()->create(['organization_unit_id' => $org->id, 'start_date' => now()->toDateString(), 'is_primary' => true, 'status' => 'active']);

        return $u;
    }

    /** Le périmètre exclut un engagement dont le besoin est hors zone. */
    public function test_scope_hides_out_of_perimeter_commitment(): void
    {
        $cA = $this->draftCommitment($this->orgA);
        $cB = $this->draftCommitment($this->orgB);
        $agent = $this->scopedManager($this->orgA);

        $scope = app(OrganizationScopeService::class);
        $query = fn () => $scope->scopeCommitments(Commitment::query(), $agent);

        $this->assertNotNull($query()->find($cA->id));
        $this->assertNull($query()->find($cB->id), 'Un engagement hors périmètre ne doit pas être résolu.');
    }

    /** Anti-IDOR : réserver un engagement hors périmètre ne le modifie pas. */
    public function test_reserve_out_of_scope_does_not_mutate(): void
    {
        $cB = $this->draftCommitment($this->orgB);
        $agent = $this->scopedManager($this->orgA);

        $this->actingAs($agent);
        try {
            Livewire::test(EngagementsIndex::class)->call('reserve', $cB->id);
        } catch (\Throwable) {
            // findOrFail scopé → 404 : comportement attendu.
        }

        $this->assertSame('draft', $cB->fresh()->status);
    }

    /** Contrôle positif : dans son périmètre, le gestionnaire réserve bien l'engagement. */
    public function test_reserve_within_scope_succeeds(): void
    {
        $cA = $this->draftCommitment($this->orgA);
        $agent = $this->scopedManager($this->orgA);

        $this->actingAs($agent);
        Livewire::test(EngagementsIndex::class)->call('reserve', $cA->id);

        $this->assertSame('reserved', $cA->fresh()->status);
    }

    /** Immuabilité : les données de fond d'un engagement visé ne peuvent plus être modifiées. */
    public function test_approved_commitment_core_fields_are_immutable(): void
    {
        $commitment = $this->approvedCommitment($this->orgA);

        $this->expectException(\RuntimeException::class);
        $commitment->update(['total_amount' => 1]);
    }

    /** Un engagement visé ne peut pas être supprimé. */
    public function test_approved_commitment_cannot_be_deleted(): void
    {
        $commitment = $this->approvedCommitment($this->orgA);

        $this->expectException(\RuntimeException::class);
        $commitment->delete();
    }

    /** Les transitions de statut d'un engagement visé restent permises (données de fond figées). */
    public function test_status_transition_allowed_on_approved(): void
    {
        $commitment = $this->approvedCommitment($this->orgA);

        $commitment->update(['status' => 'transmitted']); // pas de champ protégé modifié
        $this->assertSame('transmitted', $commitment->fresh()->status);
    }

    /** createFromNeed reprend l'objet, l'imputation PAP et initialise la décomposition financière. */
    public function test_commitment_inherits_need_data(): void
    {
        $need = $this->approvedNeed($this->orgA);
        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $commitment = app(CommitmentService::class)->createFromNeed($need, $tp->id, $this->admin->id);

        $this->assertSame($need->subject, $commitment->subject);
        $this->assertSame($need->pap_status, $commitment->pap_status);
        $this->assertSame($this->admin->id, $commitment->manager_id);
        $this->assertEqualsWithDelta((float) $need->estimated_amount, (float) $commitment->amount_ht, 0.01);
    }

    /** Le visa horodate l'approbation, trace le valideur et la date d'engagement. */
    public function test_approval_stamps_metadata(): void
    {
        $commitment = $this->approvedCommitment($this->orgA);

        $this->assertNotNull($commitment->approved_at);
        $this->assertNotNull($commitment->engaged_at);
        $this->assertSame($this->checker->id, $commitment->validated_by);
        $this->assertSame(CommitmentStatus::Approved, $commitment->statusEnum());
    }
}
