<?php

namespace Tests\Feature;

use App\Livewire\Ordonnancements\Index;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 7 « Ordonnancement » — Écrans : liste filtrable (statut / type) + bandeau de synthèse par étape.
 */
class PaymentOrderScreenTest extends TestCase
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

    private function validatedLiquidation(float $amount): Liquidation
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-O7-'.(++$this->seq),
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
            'reference' => 'CTR-O7-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-O7'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** L'écran se rend avec le bandeau de synthèse par étape. */
    public function test_index_renders_with_synthesis_banner(): void
    {
        $svc = app(PaymentOrderService::class);
        $order = $svc->createFromLiquidation($this->validatedLiquidation(10_000_000)->fresh(), $this->manager->id);

        Livewire::actingAs($this->manager)
            ->test(Index::class)
            ->assertOk()
            ->assertSee('À émettre / signer')
            ->assertSee('Pris en charge')
            ->assertSee($order->reference);
    }

    /** Le filtre « type » restreint la liste aux ordonnancements du type choisi. */
    public function test_type_filter_narrows_list(): void
    {
        $svc = app(PaymentOrderService::class);
        $unique = $svc->createFromLiquidation($this->validatedLiquidation(10_000_000)->fresh(), $this->manager->id);
        $partial = $svc->createFromLiquidation($this->validatedLiquidation(20_000_000)->fresh(), $this->manager->id, 8_000_000);

        $this->assertSame('unique', $unique->order_type);
        $this->assertSame('partial', $partial->order_type);

        Livewire::actingAs($this->manager)
            ->test(Index::class)
            ->set('typeFilter', 'partial')
            ->assertSee($partial->reference)
            ->assertDontSee($unique->reference);
    }

    /** La recherche par référence de liquidation retrouve l'ordonnancement rattaché. */
    public function test_search_by_liquidation_reference(): void
    {
        $svc = app(PaymentOrderService::class);
        $liq = $this->validatedLiquidation(10_000_000);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id);

        Livewire::actingAs($this->manager)
            ->test(Index::class)
            ->set('search', $liq->reference)
            ->assertSee($order->reference)
            ->set('search', 'ZZZ-INEXISTANT')
            ->assertDontSee($order->reference);
    }
}
