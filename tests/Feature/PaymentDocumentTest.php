<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Document;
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
use App\Services\Expenditure\PaymentBatchDocumentService;
use App\Services\Expenditure\PaymentBatchService;
use App\Services\Expenditure\PaymentDocumentService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot 8 « Paiement » — PDF fiche de paiement / bordereau de virements : filigranes, GED immuable, QR.
 */
class PaymentDocumentTest extends TestCase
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

    /** Paiement exécuté via le circuit complet (préparation → confirmation d'exécution). */
    private function executedPayment(float $amount): Payment
    {
        $order = $this->issuedOrder($amount);
        $svc = app(PaymentService::class);
        $payment = $svc->prepare($order->fresh(), ['amount' => $amount], $this->manager->id);
        $svc->submit($payment->fresh(), $this->manager->id);
        $svc->validate($payment->fresh(), $this->accountant->id);
        $svc->sign($payment->fresh(), $this->accountant->id);
        $svc->transmit($payment->fresh(), $this->accountant->id);
        $svc->confirmExecution($payment->fresh(), ['bank_reference' => 'BK-DOC'], $this->accountant->id);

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
            'reference' => 'EB-P8-'.(++$this->seq),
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
            'reference' => 'CTR-P8-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-P8'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Un paiement non exécuté produit une édition PROVISOIRE filigranée, jamais archivée. */
    public function test_provisional_sheet_not_archived(): void
    {
        $svc = app(PaymentDocumentService::class);
        $payment = app(PaymentService::class)->prepare($this->issuedOrder(10_000_000)->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $out = $svc->download($payment->fresh(), $this->manager);
        $this->assertStringContainsString('provisoire', $out['filename']);
        $this->assertStringStartsWith('%PDF', $out['bytes']);
        $this->assertNull($svc->archivedSheet($payment->fresh()));
    }

    /** La fiche d'un paiement exécuté est archivée une seule fois (scellée) ; le tirage suivant est une COPIE. */
    public function test_sheet_archived_once_then_copy(): void
    {
        $svc = app(PaymentDocumentService::class);
        $payment = $this->executedPayment(10_000_000);

        $first = $svc->download($payment->fresh(), $this->manager);
        $this->assertStringStartsWith('%PDF', $first['bytes']);
        $this->assertStringNotContainsString('copie', $first['filename']);

        $doc = $svc->archivedSheet($payment->fresh());
        $this->assertNotNull($doc);
        $this->assertTrue((bool) $doc->legal_hold);

        $second = $svc->download($payment->fresh(), $this->manager);
        $this->assertStringContainsString('copie', $second['filename']);
        $this->assertSame(1, Document::query()
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'Payment')->where('entity_id', $payment->id))
            ->count());
    }

    /** Le bordereau de virements est provisoire tant que non transmis ; transmis, il est archivé une fois. */
    public function test_batch_slip_provisional_then_archived(): void
    {
        $doc = app(PaymentBatchDocumentService::class);
        $batchSvc = app(PaymentBatchService::class);
        $svc = app(PaymentService::class);

        $order = $this->issuedOrder(10_000_000);
        $payment = $svc->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $svc->submit($payment->fresh(), $this->manager->id);
        $svc->validate($payment->fresh(), $this->accountant->id);
        $batch = $batchSvc->createBatch([$payment->id], $this->account->id, $this->manager->id);

        $prov = $doc->download($batch->fresh(), $this->manager);
        $this->assertStringContainsString('provisoire', $prov['filename']);
        $this->assertNull($doc->archivedSlip($batch->fresh()));

        $batchSvc->sign($batch->fresh(), $this->accountant->id);
        $batch = $batchSvc->transmit($batch->fresh(), $this->accountant->id);

        $official = $doc->download($batch->fresh(), $this->manager);
        $this->assertStringStartsWith('%PDF', $official['bytes']);
        $this->assertNotNull($doc->archivedSlip($batch->fresh()));
    }

    /** La route de la fiche renvoie un PDF (bout en bout). */
    public function test_sheet_route_returns_pdf(): void
    {
        $payment = $this->executedPayment(10_000_000);

        $response = $this->actingAs($this->manager)->get(route('depense.paiements.fiche', $payment));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }
}
