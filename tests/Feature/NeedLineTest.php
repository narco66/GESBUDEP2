<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot 3 « État de Besoins » — Lignes riches, imputation par ligne & calculs serveur.
 */
class NeedLineTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $checker;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->exercise = Exercise::current();
        $this->requester = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->checker = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->actingAs($this->requester);
    }

    /** @return array{0: BudgetLine, 1: BudgetLine} deux lignes budgétaires XAF distinctes */
    private function twoBudgetLines(): array
    {
        $versionId = Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id;
        $xaf = Currency::query()->where('code', 'XAF')->firstOrFail();

        $lines = BudgetLine::query()
            ->where('budget_version_id', $versionId)
            ->where('currency_id', $xaf->id)
            ->orderBy('code')
            ->take(2)
            ->get();

        return [$lines[0], $lines[1]];
    }

    private function org(): OrganizationUnit
    {
        return OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
    }

    /** Les montants de ligne et le total sont recalculés côté serveur, jamais repris du client. */
    public function test_server_recomputes_amounts_ignoring_client_values(): void
    {
        [$lineA] = $this->twoBudgetLines();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-L3-'.(++$this->seq),
            'organization_unit_id' => $this->org()->id,
            'budget_line_id' => $lineA->id,
            'subject' => 'Calculs serveur',
            'need_type' => 'goods',
            'currency_id' => $lineA->currency_id,
            'lines' => [
                // estimated_amount volontairement faux : doit être ignoré (5 × 2000 = 10000).
                ['item_type' => 'goods', 'description' => 'A', 'quantity' => 5, 'unit_price' => 2000, 'estimated_amount' => 999999],
                ['item_type' => 'goods', 'description' => 'B', 'quantity' => 3, 'unit_price' => 1500, 'estimated_amount' => 0],
            ],
        ], $this->requester->id);

        $lines = $need->fresh('lines')->lines->keyBy('description');
        $this->assertEqualsWithDelta(10000, (float) $lines['A']->estimated_amount, 0.0001);
        $this->assertEqualsWithDelta(4500, (float) $lines['B']->estimated_amount, 0.0001);
        $this->assertEqualsWithDelta(14500, (float) $need->fresh()->estimated_amount, 0.0001);
    }

    /** L'unité de mesure est persistée sur la ligne. */
    public function test_unit_of_measure_is_persisted(): void
    {
        [$lineA] = $this->twoBudgetLines();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-L3-'.(++$this->seq),
            'organization_unit_id' => $this->org()->id,
            'budget_line_id' => $lineA->id,
            'subject' => 'Unité',
            'need_type' => 'services',
            'currency_id' => $lineA->currency_id,
            'lines' => [
                ['item_type' => 'services', 'description' => 'Mission', 'unit_of_measure' => 'jour', 'quantity' => 4, 'unit_price' => 50000, 'estimated_amount' => 0],
            ],
        ], $this->requester->id);

        $this->assertSame('jour', $need->fresh('lines')->lines->first()->unit_of_measure);
    }

    /** L'imputation par ligne est reportée à l'engagement ; une ligne sans imputation hérite de l'en-tête. */
    public function test_per_line_imputation_flows_to_commitment(): void
    {
        [$lineA, $lineB] = $this->twoBudgetLines();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-L3-'.(++$this->seq),
            'organization_unit_id' => $this->org()->id,
            'budget_line_id' => $lineA->id, // imputation d'en-tête
            'subject' => 'Imputation par ligne',
            'need_type' => 'goods',
            'currency_id' => $lineA->currency_id,
            'lines' => [
                ['item_type' => 'goods', 'description' => 'Ligne imputée B', 'quantity' => 1, 'unit_price' => 1000000, 'estimated_amount' => 0, 'budget_line_id' => $lineB->id],
                ['item_type' => 'goods', 'description' => 'Ligne héritée', 'quantity' => 1, 'unit_price' => 500000, 'estimated_amount' => 0, 'budget_line_id' => null],
            ],
        ], $this->requester->id);

        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->checker);
        app(NeedService::class)->approve($need->fresh(), $this->checker->id);
        $this->actingAs($this->requester);

        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $commitment = app(CommitmentService::class)->createFromNeed($need->fresh(), $tp->id, $this->requester->id);

        $byDesc = $commitment->lines->keyBy('description');
        $this->assertSame($lineB->id, $byDesc['Ligne imputée B']->budget_line_id);
        $this->assertSame($lineA->id, $byDesc['Ligne héritée']->budget_line_id);
    }

    /** La re-synchronisation des lignes (édition) recalcule le total et remplace les lignes. */
    public function test_sync_lines_recomputes_total(): void
    {
        [$lineA] = $this->twoBudgetLines();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-L3-'.(++$this->seq),
            'organization_unit_id' => $this->org()->id,
            'budget_line_id' => $lineA->id,
            'subject' => 'Sync',
            'need_type' => 'goods',
            'currency_id' => $lineA->currency_id,
            'lines' => [['item_type' => 'goods', 'description' => 'X', 'quantity' => 1, 'unit_price' => 1000, 'estimated_amount' => 0]],
        ], $this->requester->id);

        app(NeedService::class)->syncLines($need->fresh(), [
            ['item_type' => 'goods', 'description' => 'Y', 'quantity' => 2, 'unit_price' => 3000, 'estimated_amount' => 0],
            ['item_type' => 'goods', 'description' => 'Z', 'quantity' => 1, 'unit_price' => 4000, 'estimated_amount' => 0],
        ]);

        $fresh = $need->fresh('lines');
        $this->assertSame(2, $fresh->lines->count());
        $this->assertEqualsWithDelta(10000, (float) $fresh->estimated_amount, 0.0001);
        // Les anciennes lignes sont conservées en soft-delete (historique).
        $this->assertSame(1, $need->lines()->onlyTrashed()->count());
    }
}
