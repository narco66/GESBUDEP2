<?php

namespace Tests\Feature;

use App\Livewire\Paiements\Index;
use App\Livewire\Paiements\Lots;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\PayerAccount;
use App\Models\Payment;
use App\Models\PaymentBatch;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Models\UserAssignment;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 7 « Paiement » — Écrans : liste filtrable + bandeau de synthèse + écran des lots.
 */
class PaymentScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private User $ordonnateur;

    private User $accountant;

    private OrganizationUnit $org;

    private Exercise $exercise;

    private PayerAccount $account;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->ordonnateur = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'ordonnateur'))->firstOrFail();
        $this->accountant = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'comptable'))->firstOrFail();
        $this->exercise = Exercise::current();
        $this->org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
        $this->account = PayerAccount::query()->where('is_default', true)->firstOrFail();
        $this->actingAs($this->manager);
    }

    private function validatedPayment(float $amount): Payment
    {
        $order = $this->issuedOrder($amount);
        $svc = app(PaymentService::class);
        $payment = $svc->prepare($order->fresh(), ['amount' => $amount], $this->manager->id);
        $svc->submit($payment->fresh(), $this->manager->id);
        $svc->validate($payment->fresh(), $this->accountant->id);

        return $payment->fresh();
    }

    private function issuedOrder(float $amount): PaymentOrder
    {
        $liq = $this->validatedLiquidation($amount);
        $svc = app(PaymentOrderService::class);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id);
        $svc->approve($order->fresh(), $this->ordonnateur->id);

        return $svc->emit($order->fresh(), $this->ordonnateur->id);
    }

    private function validatedLiquidation(float $amount): Liquidation
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-P7-'.(++$this->seq),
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
            'reference' => 'CTR-P7-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-P7'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** L'écran de liste se rend avec le bandeau de synthèse par étape. */
    public function test_index_renders_with_synthesis(): void
    {
        $payment = app(PaymentService::class)->prepare($this->issuedOrder(10_000_000)->fresh(), ['amount' => 10_000_000], $this->manager->id);

        Livewire::actingAs($this->manager)
            ->test(Index::class)
            ->assertOk()
            ->assertSee('À préparer')
            ->assertSee('Transmis banque')
            ->assertSee($payment->reference);
    }

    /** Le filtre « type » restreint la liste. */
    public function test_type_filter_narrows_list(): void
    {
        $svc = app(PaymentService::class);
        $total = $svc->prepare($this->issuedOrder(10_000_000)->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $partial = $svc->prepare($this->issuedOrder(20_000_000)->fresh(), ['amount' => 8_000_000], $this->manager->id);

        Livewire::actingAs($this->manager)
            ->test(Index::class)
            ->set('typeFilter', 'partial')
            ->assertSee($partial->reference)
            ->assertDontSee($total->reference);
    }

    /** L'écran des lots se rend et le comptable peut constituer un lot. */
    public function test_lots_screen_creates_batch(): void
    {
        // Le comptable (rôle non global) doit couvrir le périmètre pour agir via l'écran.
        UserAssignment::query()->updateOrCreate(
            ['user_id' => $this->accountant->id, 'organization_unit_id' => $this->org->id],
            ['start_date' => now()->toDateString(), 'is_primary' => false, 'status' => 'active'],
        );
        $p1 = $this->validatedPayment(10_000_000);
        $p2 = $this->validatedPayment(6_000_000);

        Livewire::actingAs($this->accountant)
            ->test(Lots::class)
            ->assertOk()
            ->assertSee($p1->reference)
            ->set('payer_account_id', $this->account->id)
            ->set('selected', [$p1->id, $p2->id])
            ->call('createBatch')
            ->assertHasNoErrors();

        $this->assertSame(1, PaymentBatch::query()->count());
    }
}
