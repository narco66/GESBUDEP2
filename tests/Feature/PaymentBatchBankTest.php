<?php

namespace Tests\Feature;

use App\Models\BankSignatory;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\PayerAccount;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentBatchService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 6 « Paiement » — Lots + signature/co-signature bancaire + transmission (BankConnector Mock).
 */
class PaymentBatchBankTest extends TestCase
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
            'reference' => 'EB-P6-'.(++$this->seq),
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
            'reference' => 'CTR-P6-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-P6'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Un lot regroupe des paiements validés et les rattache au compte payeur. */
    public function test_create_batch_groups_validated_payments(): void
    {
        $svc = app(PaymentBatchService::class);
        $p1 = $this->validatedPayment(10_000_000);
        $p2 = $this->validatedPayment(6_000_000);

        $batch = $svc->createBatch([$p1->id, $p2->id], $this->account->id, $this->manager->id);

        $this->assertSame('draft', $batch->status);
        $this->assertSame(2, (int) $batch->items_count);
        $this->assertEqualsWithDelta(16_000_000, (float) $batch->total_amount, 0.01);
        $this->assertSame($this->account->id, $p1->fresh()->payer_account_id);
    }

    /** Seul un paiement validé peut être mis en lot. */
    public function test_batch_requires_validated_payment(): void
    {
        $svc = app(PaymentBatchService::class);
        $order = $this->issuedOrder(10_000_000);
        $draft = app(PaymentService::class)->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $this->expectException(ValidationException::class);
        $svc->createBatch([$draft->id], $this->account->id, $this->manager->id);
    }

    /** La signature exige une habilitation bancaire couvrant le compte et le montant. */
    public function test_sign_requires_habilitation(): void
    {
        $svc = app(PaymentBatchService::class);
        $p = $this->validatedPayment(10_000_000);
        $batch = $svc->createBatch([$p->id], $this->account->id, $this->manager->id);

        // Le gestionnaire n'est pas signataire bancaire habilité.
        $this->expectException(ValidationException::class);
        $svc->sign($batch->fresh(), $this->manager->id);
    }

    /** La co-signature obligatoire impose deux signatures distinctes avant de « signer » le lot. */
    public function test_cosign_requires_two_distinct_signatures(): void
    {
        $svc = app(PaymentBatchService::class);
        // Deux signataires habilités avec co-signature obligatoire.
        foreach ([[$this->accountant, 'SIGB-A'], [$this->controller, 'SIGB-B']] as [$user, $ref]) {
            BankSignatory::query()->create([
                'reference' => $ref, 'user_id' => $user->id, 'payer_account_id' => null,
                'ceiling' => 3_000_000_000, 'valid_from' => $this->exercise->fiscal_year.'-01-01',
                'requires_cosign' => true, 'status' => 'active',
            ]);
        }
        $p = $this->validatedPayment(10_000_000);
        $batch = $svc->createBatch([$p->id], $this->account->id, $this->manager->id);

        $svc->sign($batch->fresh(), $this->accountant->id);
        $this->assertSame('in_signature', $batch->fresh()->status);

        $svc->sign($batch->fresh(), $this->controller->id);
        $this->assertSame('signed', $batch->fresh()->status);
        $this->assertSame('signed', $p->fresh()->status);
    }

    /** Transmission acceptée par la banque puis confirmation : les paiements sont exécutés et la trésorerie débitée. */
    public function test_transmit_accepted_then_confirm_executes(): void
    {
        $svc = app(PaymentBatchService::class);
        $before = (float) $this->account->available_balance;
        $p = $this->validatedPayment(10_000_000);
        $batch = $svc->createBatch([$p->id], $this->account->id, $this->manager->id);
        $svc->sign($batch->fresh(), $this->accountant->id); // signataire seedé (sans co-signature)

        $batch = $svc->transmit($batch->fresh(), $this->accountant->id);
        $this->assertSame('transmitted', $batch->status);
        $this->assertSame('accepted', $batch->transmissions()->value('status'));
        $this->assertSame('transmitted', $p->fresh()->status);

        $svc->confirmExecution($batch->fresh(), $this->accountant->id, ['bank_reference' => 'BK-LOT-1']);
        $this->assertSame('executed', $batch->fresh()->status);
        $this->assertSame('executed', $p->fresh()->status);
        $this->assertEqualsWithDelta($before - 10_000_000, (float) $this->account->fresh()->available_balance, 0.01);
    }

    /** Un rejet bancaire passe le lot et ses paiements en « rejeté par la banque ». */
    public function test_transmit_rejected_by_bank(): void
    {
        config(['bank.mock_force_status' => 'rejected']);
        $svc = app(PaymentBatchService::class);
        $p = $this->validatedPayment(10_000_000);
        $batch = $svc->createBatch([$p->id], $this->account->id, $this->manager->id);
        $svc->sign($batch->fresh(), $this->accountant->id);

        $batch = $svc->transmit($batch->fresh(), $this->accountant->id);
        $this->assertSame('rejected', $batch->status);
        $this->assertSame('rejected_by_bank', $p->fresh()->status);
    }

    /** Idempotence : un lot déjà transmis (transmission active) ne peut pas être re-transmis. */
    public function test_transmission_is_idempotent(): void
    {
        $svc = app(PaymentBatchService::class);
        $p = $this->validatedPayment(10_000_000);
        $batch = $svc->createBatch([$p->id], $this->account->id, $this->manager->id);
        $svc->sign($batch->fresh(), $this->accountant->id);
        $svc->transmit($batch->fresh(), $this->accountant->id);

        $this->expectException(ValidationException::class);
        $svc->transmit($batch->fresh(), $this->accountant->id);
    }
}
