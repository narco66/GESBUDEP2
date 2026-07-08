<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\PaymentsToReconcileNotification;
use App\Reports\ReportRegistry;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 9 « Paiement » — Comptabilisation/rapprochement + régularisation/annulation + reporting RPT-PAY-01 + notifs.
 */
class PaymentReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private User $ordonnateur;

    private User $accountant;

    private OrganizationUnit $org;

    private Exercise $exercise;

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
        $this->actingAs($this->manager);
    }

    private function executedPayment(float $amount): Payment
    {
        $order = $this->issuedOrder($amount);
        $svc = app(PaymentService::class);
        $payment = $svc->prepare($order->fresh(), ['amount' => $amount], $this->manager->id);
        $svc->submit($payment->fresh(), $this->manager->id);
        $svc->validate($payment->fresh(), $this->accountant->id);
        $svc->sign($payment->fresh(), $this->accountant->id);
        $svc->transmit($payment->fresh(), $this->accountant->id);
        $svc->confirmExecution($payment->fresh(), ['bank_reference' => 'BK-R'], $this->accountant->id);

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
            'reference' => 'EB-P9-'.(++$this->seq),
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
            'reference' => 'CTR-P9-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-P9'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Comptabilisation puis rapprochement d'un paiement exécuté. */
    public function test_account_then_reconcile(): void
    {
        $svc = app(PaymentService::class);
        $payment = $this->executedPayment(10_000_000);

        $svc->account($payment->fresh(), $this->accountant->id);
        $this->assertSame('accounted', $payment->fresh()->status);

        $svc->reconcile($payment->fresh());
        $this->assertSame('reconciled', $payment->fresh()->status);
    }

    /** Un paiement exécuté ne peut pas être annulé directement (régularisation requise). */
    public function test_executed_payment_cannot_be_cancelled(): void
    {
        $svc = app(PaymentService::class);
        $payment = $this->executedPayment(10_000_000);

        $this->expectException(ValidationException::class);
        $svc->cancel($payment->fresh(), $this->accountant->id, 'Erreur');
    }

    /** Un paiement rejeté par la banque est régularisé en une nouvelle version rattachée. */
    public function test_regularize_creates_versioned_replacement(): void
    {
        $svc = app(PaymentService::class);
        // Amène un paiement au statut rejeté par la banque.
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $payment->update(['status' => 'rejected_by_bank']);

        $new = $svc->regularize($payment->fresh(), [], $this->manager->id);

        $this->assertSame('regularized', $payment->fresh()->status);
        $this->assertSame('regularization', $new->payment_type);
        $this->assertSame(2, (int) $new->version);
        $this->assertSame($payment->id, $new->parent_payment_id);
    }

    /** Le rapport RPT-PAY-01 est enregistré et consolide les paiements exécutés (mesure en delta). */
    public function test_rpt_pay_01_registered_and_generates(): void
    {
        $registry = app(ReportRegistry::class);
        $this->assertTrue($registry->all()->contains(fn ($r) => $r->code() === 'RPT-PAY-01'));

        $report = $registry->get('RPT-PAY-01');
        $before = collect($report->generate($this->exercise)['rows'])->firstWhere(0, 'TOTAL');

        $this->executedPayment(10_000_000);

        $after = collect($report->generate($this->exercise)['rows'])->firstWhere(0, 'TOTAL');
        $this->assertEqualsWithDelta(10_000_000, (float) $after[2] - (float) $before[2], 0.01); // colonne « Net payé »
    }

    /** La commande notifie les comptables des paiements exécutés à rapprocher. */
    public function test_notify_payments_to_reconcile(): void
    {
        $this->executedPayment(10_000_000);

        Notification::fake();
        Artisan::call('payments:notify-to-reconcile');

        Notification::assertSentTo($this->accountant, PaymentsToReconcileNotification::class);
    }
}
