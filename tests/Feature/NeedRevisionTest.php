<?php

namespace Tests\Feature;

use App\Livewire\Besoins\Revision;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\NeedVersion;
use App\Models\User;
use App\Services\Expenditure\NeedRevisionService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\NeedVersioningService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Modification des besoins — Lot 4 : versionnage par snapshots immuables et circuit de révision
 * (demande → autorisation SoD → application → nouvelle version), version validée conservée.
 */
class NeedRevisionTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $authorizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->requester = User::query()->where('username', 'initiateur')->firstOrFail();
        $this->authorizer = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    private function approvedNeed(): Need
    {
        $exercise = Exercise::current();
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $ownUnitId = app(OrganizationScopeService::class)->organizationUnitIdsFor($this->requester)[0];

        $service = app(NeedService::class);
        $need = $service->create([
            'exercise_id' => $exercise->id,
            'reference' => $service->generateReference($exercise->fiscal_year),
            'organization_unit_id' => $ownUnitId,
            'budget_line_id' => $line->id,
            'subject' => 'Objet validé',
            'need_type' => 'goods',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 1, 'unit_price' => 1000]],
        ], $this->requester->id);

        $service->submit($need);
        $service->approve($need->refresh(), $this->authorizer->id);

        return $need->refresh();
    }

    /** Le snapshot fige un besoin en version immuable numérotée. */
    public function test_versioning_snapshot(): void
    {
        $need = $this->approvedNeed();
        $version = app(NeedVersioningService::class)->snapshot($need, ['reason' => 'Baseline', 'user_id' => $this->requester->id]);

        $this->assertSame(1, $version->version_no);
        $this->assertStringEndsWith('-V1', $version->version_label);
        $this->assertSame(1, $version->lines()->count());
        $this->assertNotEmpty($version->sha256);
        $this->assertSame(1, $need->fresh()->current_version_no);
    }

    /** Le circuit de révision fige la version validée puis crée une nouvelle version. */
    public function test_revision_flow_preserves_validated_version(): void
    {
        $need = $this->approvedNeed();
        $service = app(NeedRevisionService::class);

        // Demande → fige V1 (validée).
        $mod = $service->requestRevision($need, $this->requester->id, ['reason' => 'Corriger l\'objet', 'fields' => ['subject']]);
        $this->assertSame('requested', $mod->status);
        $this->assertSame(1, NeedVersion::query()->where('need_id', $need->id)->count());

        // Autorisation (SoD : autorisateur ≠ demandeur) → under_revision.
        $service->authorizeRevision($mod, $this->authorizer->id, ['authorization_reference' => 'DEC-2026-01']);
        $need->refresh();
        $this->assertSame('under_revision', $need->status);
        $this->assertSame(['subject'], $need->unlocked_fields);

        // Application → V2. Changement d'objet = administratif → re-validation automatique (reste approuvé).
        $version = $service->applyRevision($need, $this->requester->id, ['subject' => 'Objet révisé']);
        $need->refresh();
        $this->assertSame(2, $version->version_no);
        $this->assertSame('approved', $need->status);
        $this->assertSame('Objet révisé', $need->subject);
        $this->assertSame(1, $need->revision_number);
        // Les DEUX versions coexistent (validée + révisée).
        $this->assertSame(2, NeedVersion::query()->where('need_id', $need->id)->count());
    }

    /** L'autorisation de révision respecte la séparation des fonctions (autorisateur ≠ demandeur). */
    public function test_authorize_revision_enforces_sod(): void
    {
        $need = $this->approvedNeed();
        $service = app(NeedRevisionService::class);
        $mod = $service->requestRevision($need, $this->requester->id, ['reason' => 'Motif', 'fields' => []]);

        $this->expectException(ValidationException::class);
        $service->authorizeRevision($mod, $this->requester->id, []); // même acteur → interdit
    }

    /** L'écran de révision se rend pour un besoin validé. */
    public function test_revision_screen_renders(): void
    {
        $need = $this->approvedNeed();

        Livewire::actingAs($this->authorizer)
            ->test(Revision::class, ['need' => $need])
            ->assertOk()
            ->assertSee('Historique des versions');
    }
}
