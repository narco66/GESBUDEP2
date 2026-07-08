<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\PaymentDecisionNotification;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 2 « Paiement » — Workflow multi-niveaux : préparation → validation → signature → transmission →
 * confirmation, séparation des fonctions et décisions motivées.
 */
class PaymentWorkflowTest extends TestCase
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
            'reference' => 'EB-P2-'.(++$this->seq),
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
            'reference' => 'CTR-P2-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-P2'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Circuit complet : préparation → soumission → validation → signature → transmission → confirmation. */
    public function test_full_workflow_prepare_to_execution(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);

        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $this->assertSame('draft', $payment->status);
        $this->assertSame('total', $payment->payment_type);

        $svc->submit($payment->fresh(), $this->manager->id);
        $this->assertSame('submitted', $payment->fresh()->status);

        $svc->validate($payment->fresh(), $this->accountant->id);
        $this->assertSame('validated', $payment->fresh()->status);

        $svc->sign($payment->fresh(), $this->accountant->id);
        $svc->transmit($payment->fresh(), $this->accountant->id);
        $this->assertSame('transmitted', $payment->fresh()->status);

        $svc->confirmExecution($payment->fresh(), ['bank_reference' => 'BK-123'], $this->accountant->id);
        $this->assertSame('executed', $payment->fresh()->status);
        $this->assertEqualsWithDelta(0, $svc->remainingToPay($order->fresh()), 0.01);
        $this->assertSame('paid', $order->fresh()->status);
    }

    /** SoD : le préparateur ne peut pas valider son propre paiement. */
    public function test_validate_requires_distinct_actor(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $svc->submit($payment->fresh(), $this->manager->id);

        $this->expectException(ValidationException::class);
        $svc->validate($payment->fresh(), $this->manager->id);
    }

    /** Le retour pour correction exige un motif et repositionne le dossier. */
    public function test_return_requires_reason(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $svc->submit($payment->fresh(), $this->manager->id);

        try {
            $svc->returnForCorrection($payment->fresh(), $this->accountant->id, '');
            $this->fail('Le retour sans motif aurait dû être bloqué.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $svc->returnForCorrection($payment->fresh(), $this->accountant->id, 'Coordonnées bancaires à vérifier');
        $this->assertSame('returned', $payment->fresh()->status);
    }

    /** Le rejet notifie le gestionnaire (multicanal). */
    public function test_reject_notifies_manager(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $svc->submit($payment->fresh(), $this->manager->id);

        Notification::fake();
        $svc->reject($payment->fresh(), 'Bénéficiaire bloqué', $this->accountant->id);

        $this->assertSame('rejected', $payment->fresh()->status);
        Notification::assertSentTo($this->manager, PaymentDecisionNotification::class);
    }

    /** Un paiement en cours peut être suspendu (motivé). */
    public function test_suspend_pending_payment(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $svc->submit($payment->fresh(), $this->manager->id);

        $svc->suspend($payment->fresh(), $this->accountant->id, 'En attente de trésorerie');
        $this->assertSame('suspended', $payment->fresh()->status);
    }

    /** SoD : le confirmateur d'exécution ne peut pas être l'émetteur de l'ordonnancement. */
    public function test_confirm_execution_blocks_issuer(): void
    {
        $svc = app(PaymentService::class);
        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $svc->submit($payment->fresh(), $this->manager->id);
        $svc->validate($payment->fresh(), $this->accountant->id);
        $svc->sign($payment->fresh(), $this->accountant->id);
        $svc->transmit($payment->fresh(), $this->accountant->id);

        // L'ordonnateur (émetteur de l'ordonnancement) ne peut pas confirmer l'exécution.
        $this->expectException(ValidationException::class);
        $svc->confirmExecution($payment->fresh(), [], $this->ordonnateur->id);
    }
}
