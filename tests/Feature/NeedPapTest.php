<?php

namespace Tests\Feature;

use App\Enums\PapAlignment;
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
use Tests\TestCase;

/**
 * Lot 4 « État de Besoins » — Rattachement PAP / hors-PAP dérivé de l'imputation (cadre RBM).
 */
class NeedPapTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private Exercise $exercise;

    private string $versionId;

    private string $xafId;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->exercise = Exercise::current();
        $this->requester = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->versionId = Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id;
        $this->xafId = Currency::query()->where('code', 'XAF')->firstOrFail()->id;
        $this->actingAs($this->requester);
    }

    private function papLine(): BudgetLine
    {
        return BudgetLine::query()
            ->where('budget_version_id', $this->versionId)
            ->where('currency_id', $this->xafId)
            ->whereNotNull('pap_item_id')
            ->firstOrFail();
    }

    private function horsPapLine(): BudgetLine
    {
        return BudgetLine::query()
            ->where('budget_version_id', $this->versionId)
            ->where('currency_id', $this->xafId)
            ->whereNull('pap_item_id')
            ->firstOrFail();
    }

    /** @param array<int, array<string, mixed>> $lines */
    private function need(BudgetLine $header, array $lines): Need
    {
        $org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();

        return app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-PAP-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $header->id,
            'subject' => 'Rattachement PAP',
            'need_type' => 'goods',
            'currency_id' => $this->xafId,
            'lines' => $lines,
        ], $this->requester->id);
    }

    private function line(?string $budgetLineId): array
    {
        return ['item_type' => 'goods', 'description' => 'L', 'quantity' => 1, 'unit_price' => 1000, 'estimated_amount' => 0, 'budget_line_id' => $budgetLineId];
    }

    /** Imputation hors-PAP → statut off_pap, sans activité PAP. */
    public function test_hors_pap_imputation_is_off_pap(): void
    {
        $need = $this->need($this->horsPapLine(), [$this->line(null)]);

        $this->assertSame(PapAlignment::OffPap, $need->fresh()->papAlignment());
        $this->assertNull($need->fresh()->pap_item_id);
    }

    /** Imputation PAP uniforme → statut aligned + activité PAP renseignée. */
    public function test_pap_imputation_is_aligned_with_activity(): void
    {
        $papLine = $this->papLine();
        $need = $this->need($papLine, [$this->line(null)]); // ligne hérite de l'en-tête PAP

        $fresh = $need->fresh();
        $this->assertSame(PapAlignment::Aligned, $fresh->papAlignment());
        $this->assertSame($papLine->pap_item_id, $fresh->pap_item_id);
    }

    /** Imputations mixtes (une PAP, une hors-PAP) → statut mixed. */
    public function test_mixed_imputations_are_mixed(): void
    {
        $papLine = $this->papLine();
        $horsPap = $this->horsPapLine();

        $need = $this->need($papLine, [
            $this->line($papLine->id),
            $this->line($horsPap->id),
        ]);

        $this->assertSame(PapAlignment::Mixed, $need->fresh()->papAlignment());
        $this->assertNull($need->fresh()->pap_item_id);
    }

    /** PAP réparti sur plusieurs activités distinctes → aligned mais sans activité d'en-tête unique. */
    public function test_multiple_pap_activities_align_without_single_item(): void
    {
        $twoPap = BudgetLine::query()
            ->where('budget_version_id', $this->versionId)
            ->where('currency_id', $this->xafId)
            ->whereNotNull('pap_item_id')
            ->get()
            ->unique('pap_item_id')
            ->take(2)
            ->values();

        if ($twoPap->count() < 2) {
            $this->markTestSkipped('Le budget seedé ne contient pas deux activités PAP distinctes.');
        }

        $need = $this->need($twoPap[0], [
            $this->line($twoPap[0]->id),
            $this->line($twoPap[1]->id),
        ]);

        $this->assertSame(PapAlignment::Aligned, $need->fresh()->papAlignment());
        $this->assertNull($need->fresh()->pap_item_id);
    }

    /** La classification est recalculée lors de la re-synchronisation des lignes (édition). */
    public function test_reclassified_on_line_edit(): void
    {
        $need = $this->need($this->papLine(), [$this->line(null)]);
        $this->assertSame(PapAlignment::Aligned, $need->fresh()->papAlignment());

        // Ré-imputation de la ligne sur une ligne hors-PAP → bascule off_pap.
        app(NeedService::class)->syncLines($need->fresh(), [$this->line($this->horsPapLine()->id)]);

        $this->assertSame(PapAlignment::OffPap, $need->fresh()->papAlignment());
        $this->assertNull($need->fresh()->pap_item_id);
    }
}
