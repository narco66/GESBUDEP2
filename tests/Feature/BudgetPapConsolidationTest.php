<?php

namespace Tests\Feature;

use App\Models\AnnualPerformancePlan;
use App\Models\Budget;
use App\Models\BudgetAllocation;
use App\Models\BudgetLine;
use App\Models\BudgetVersion;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\PapItem;
use App\Models\PapVersion;
use App\Models\RbmNode;
use App\Models\RbmNodeType;
use App\Models\RbmVersion;
use App\Services\Budget\BudgetImportService;
use App\Services\Budget\BudgetLedgerService;
use App\Services\Budget\PapBudgetLinkService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetPapConsolidationTest extends TestCase
{
    use RefreshDatabase;

    private function freshVersion(Exercise $exercise): BudgetVersion
    {
        $budget = Budget::query()->firstOrCreate(
            ['exercise_id' => $exercise->id],
            ['code' => 'BUD-TEST', 'label' => 'Budget test', 'status' => 'active']
        );
        $version = BudgetVersion::query()->create([
            'budget_id' => $budget->id,
            'version_no' => 9999,
            'version_type' => 'initial',
            'status' => 'approved',
        ]);
        $budget->update(['current_version_id' => $version->id]);

        return $version;
    }

    private function line(BudgetVersion $version, string $code, float $amount, ?string $papItemId): void
    {
        $currencyId = Currency::query()->value('id');
        $line = BudgetLine::query()->create([
            'budget_version_id' => $version->id,
            'pap_item_id' => $papItemId,
            'code' => $code,
            'label' => 'Ligne '.$code,
            'currency_id' => $currencyId,
        ]);
        BudgetAllocation::query()->create([
            'budget_line_id' => $line->id,
            'original_amount' => $amount,
            'revised_amount' => $amount,
            'status' => 'active',
        ]);
    }

    public function test_global_budget_equals_pap_plus_hors_pap(): void
    {
        $this->seed(DatabaseSeeder::class);
        $exercise = Exercise::current();
        $version = $this->freshVersion($exercise);

        // Hors PAP : 1 000 + 500 = 1 500
        $this->line($version, 'H1', 1_000, null);
        $this->line($version, 'H2', 500, null);
        // PAP : 300 + 200 = 500
        $this->line($version, 'PAP-1', 300, (string) \Illuminate\Support\Str::uuid());
        $this->line($version, 'PAP-2', 200, (string) \Illuminate\Support\Str::uuid());

        $split = app(BudgetLedgerService::class)->partitionedTotals($version->id);

        $this->assertSame(1_500.0, $split['hors_pap']['revised']);
        $this->assertSame(500.0, $split['pap']['revised']);
        $this->assertSame(2_000.0, $split['global']['revised']);
        // Invariant central demandé.
        $this->assertSame(
            $split['global']['revised'],
            $split['hors_pap']['revised'] + $split['pap']['revised'],
            'Budget global doit égaler Budget PAP + Budget hors PAP'
        );
    }

    public function test_pap_link_excludes_assises_pillar_and_avoids_double_counting(): void
    {
        $this->seed(DatabaseSeeder::class);
        $exercise = Exercise::current();
        $version = $this->freshVersion($exercise);

        // Budget par nature (hors PAP) incluant les assises (chap. 209) : 17 940...
        $this->line($version, '66101', 10_000, null);
        $this->line($version, '20911', 1_525, null); // assises, hors PAP

        // Construction d'un mini-PAP : pilier 201 (programmes) et pilier 209 (assises, doublon).
        $typeId = RbmNodeType::query()->value('id');
        $rbm = RbmVersion::query()->create([
            'exercise_id' => $exercise->id, 'version_no' => 9999, 'status' => 'active', 'effective_from' => $exercise->start_date ?? now(),
        ]);
        $mk = fn (string $code, ?string $parentId) => RbmNode::query()->create([
            'version_id' => $rbm->id, 'node_type_id' => $typeId, 'parent_id' => $parentId,
            'code' => $code, 'label' => 'Noeud '.$code, 'status' => 'active',
        ]);
        $p201 = $mk('201', null);
        $c2011 = $mk('2011', $p201->id);
        $p209 = $mk('209', null);
        $c2091 = $mk('2091', $p209->id);

        // Réutilise le plan de l'exercice (le service résout le PAP par exercice) et le pointe
        // vers la version de test, pour un scénario déterministe.
        $plan = AnnualPerformancePlan::query()->firstOrCreate(
            ['exercise_id' => $exercise->id],
            ['code' => 'PAP-TEST', 'label' => 'PAP test', 'status' => 'approved']
        );
        $pv = PapVersion::query()->create([
            'pap_id' => $plan->id, 'rbm_version_id' => $rbm->id, 'version_no' => 9999, 'status' => 'approved',
        ]);
        $plan->update(['current_version_id' => $pv->id]);

        $item = fn (RbmNode $n, float $cost) => PapItem::query()->create([
            'pap_version_id' => $pv->id, 'rbm_node_id' => $n->id, 'planned_cost' => $cost, 'status' => 'active',
        ]);
        // Pilier 201 = 1000, dont 600 sur l'activité 2011 (résidu 201 = 400).
        $item($p201, 1_000);
        $item($c2011, 600);
        // Pilier 209 (assises) = 500 : doit être EXCLU (déjà dans le hors PAP).
        $item($p209, 500);
        $item($c2091, 500);

        $result = app(PapBudgetLinkService::class)->link($exercise);

        // PAP matérialisé = pilier 201 uniquement (résidu 400 + feuille 600 = 1000), 209 exclu.
        $this->assertSame(1_000.0, round($result['total'], 2));
        $this->assertSame(500.0, round($result['excluded_pillar_total'], 2));
        $this->assertSame(2, $result['lines']);

        // Aucune ligne PAP ne provient du pilier 209.
        $this->assertDatabaseMissing('budget_lines', ['budget_version_id' => $version->id, 'code' => 'PAP-209']);
        $this->assertDatabaseMissing('budget_lines', ['budget_version_id' => $version->id, 'code' => 'PAP-2091']);

        // Consolidation : hors PAP (11 525) + PAP (1 000) = global (12 525), sans double compter les assises.
        $split = app(BudgetLedgerService::class)->partitionedTotals($version->id);
        $this->assertSame(11_525.0, $split['hors_pap']['revised']);
        $this->assertSame(1_000.0, $split['pap']['revised']);
        $this->assertSame(12_525.0, $split['global']['revised']);
        $this->assertSame($split['global']['revised'], $split['hors_pap']['revised'] + $split['pap']['revised']);
    }

    public function test_import_replaces_lines_even_when_ledger_entries_exist(): void
    {
        $this->seed(DatabaseSeeder::class);
        $exercise = Exercise::current();
        $version = $this->freshVersion($exercise);

        $currencyId = Currency::query()->value('id');
        $budget = Budget::query()->firstOrCreate(
            ['exercise_id' => $exercise->id],
            ['code' => 'BUD-TEST-2026', 'label' => 'Budget test 2026', 'status' => 'active']
        );
        $importVersion = BudgetVersion::query()->firstOrCreate([
            'budget_id' => $budget->id,
            'version_no' => BudgetImportService::IMPORT_VERSION_NO,
        ], [
            'version_type' => 'initial',
            'status' => 'approved',
        ]);
        $budget->update(['current_version_id' => $importVersion->id]);

        $line = BudgetLine::query()->create([
            'budget_version_id' => $importVersion->id,
            'code' => '99999',
            'label' => 'Line 99999',
            'currency_id' => $currencyId,
        ]);
        BudgetAllocation::query()->create([
            'budget_line_id' => $line->id,
            'original_amount' => 100,
            'revised_amount' => 100,
            'status' => 'active',
        ]);
        \App\Models\BudgetLedgerEntry::query()->create([
            'exercise_id' => $exercise->id,
            'budget_line_id' => $line->id,
            'entry_type' => 'opening',
            'business_date' => $exercise->start_date ?? now(),
            'debit' => 100,
            'credit' => 0,
        ]);

        $rows = [
            ['code' => '99999', 'label' => 'Updated line', 'amount' => 200, 'level' => 4],
        ];
        app(BudgetImportService::class)->import($rows, $exercise);

        $this->assertDatabaseMissing('budget_lines', ['id' => $line->id]);
        $this->assertDatabaseMissing('budget_ledger_entries', ['budget_line_id' => $line->id]);
        $this->assertDatabaseHas('budget_lines', ['budget_version_id' => $importVersion->id, 'code' => '99999', 'label' => 'Updated line']);
    }
}
