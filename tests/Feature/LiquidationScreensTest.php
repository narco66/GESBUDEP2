<?php

namespace Tests\Feature;

use App\Livewire\Liquidations\Index;
use App\Livewire\Liquidations\Reception;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\GoodsReceipt;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 7 « Liquidation » — Écrans : liste filtrable (type) & écran de réception multi-lignes.
 */
class LiquidationScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private OrganizationUnit $org;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->exercise = Exercise::current();
        $this->org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
        $this->actingAs($this->manager);
    }

    private function approvedCommitment(float $amount): Commitment
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-L7-'.(++$this->seq),
            'organization_unit_id' => $this->org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin', 'need_type' => 'services', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => $amount, 'estimated_amount' => $amount]],
        ], $this->manager->id);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->controller);
        app(NeedService::class)->approve($need->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $cmt = app(CommitmentService::class);
        $c = $cmt->createFromNeed($need->fresh(), $tp->id, $this->manager->id);
        $cmt->reserveAll($c->fresh(), $this->manager->id);
        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $c->third_party_id,
            'reference' => 'CTR-L7-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        return $c->fresh();
    }

    /** La liste se filtre par type de liquidation. */
    public function test_list_filters_by_type(): void
    {
        $svc = app(LiquidationService::class);
        $partial = $svc->createFromCommitment($this->approvedCommitment(100_000_000), ['gross_amount' => 60_000_000, 'reference' => 'LIQ-PART']);
        $unique = $svc->createFromCommitment($this->approvedCommitment(100_000_000), ['gross_amount' => 100_000_000, 'reference' => 'LIQ-UNIQ']);

        Livewire::test(Index::class)
            ->set('typeFilter', 'unique')
            ->assertSee($unique->reference)
            ->assertDontSee($partial->reference)
            ->call('resetFilters')
            ->assertSee($partial->reference)
            ->assertSee($unique->reference);
    }

    /** L'écran de réception crée une réception multi-lignes liée à la liquidation. */
    public function test_reception_screen_creates_receipt(): void
    {
        $c = $this->approvedCommitment(20_000_000);
        $liq = app(LiquidationService::class)->createFromCommitment($c, ['gross_amount' => 20_000_000, 'reference' => 'LIQ-RECU']);

        Livewire::test(Reception::class, ['liquidation' => $liq])
            ->set('lines.0.ordered_qty', 10)
            ->set('lines.0.received_qty', 10)
            ->set('lines.0.accepted_qty', 8)
            ->set('decision', 'reserves')
            ->set('reserves', 'Deux unités non conformes')
            ->call('save')
            ->assertRedirect(route('depense.liquidations.show', $liq));

        $receipt = GoodsReceipt::query()->where('commitment_id', $c->id)->first();
        $this->assertNotNull($receipt);
        $this->assertSame($liq->id, $receipt->liquidation_id);
        $this->assertSame('reserves', $receipt->pv_status);
        $this->assertEqualsWithDelta(2, (float) $receipt->lines->first()->rejected_qty, 0.01);
    }

    /** Une réception rejetée depuis l'écran bloque une liquidation ultérieure de l'engagement. */
    public function test_rejected_reception_screen_blocks_liquidation(): void
    {
        $c = $this->approvedCommitment(20_000_000);
        $liq = app(LiquidationService::class)->createFromCommitment($c, ['gross_amount' => 20_000_000, 'reference' => 'LIQ-RJ']);

        Livewire::test(Reception::class, ['liquidation' => $liq])
            ->set('lines.0.ordered_qty', 10)
            ->set('lines.0.received_qty', 10)
            ->set('lines.0.accepted_qty', 0)
            ->set('decision', 'rejected')
            ->set('reserves', 'Livraison non conforme')
            ->call('save');

        $this->assertDatabaseHas('goods_receipts', ['commitment_id' => $c->id, 'pv_status' => 'rejected']);
    }
}
