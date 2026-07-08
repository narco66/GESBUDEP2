<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\AccountingTransmissionService;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\MandateBatchDocumentService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderDocumentService;
use App\Services\Expenditure\PaymentOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot 8 « Ordonnancement » — PDF mandat / bordereau : filigranes, archivage GED immuable, QR.
 */
class PaymentOrderDocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private User $ordonnateur;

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
            'reference' => 'EB-O8-'.(++$this->seq),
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
            'reference' => 'CTR-O8-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-O8'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Un ordonnancement non officiel produit une édition PROVISOIRE filigranée, jamais archivée. */
    public function test_provisional_mandate_is_not_archived(): void
    {
        $svc = app(PaymentOrderDocumentService::class);
        $order = app(PaymentOrderService::class)->createFromLiquidation($this->validatedLiquidation(10_000_000)->fresh(), $this->manager->id);

        $out = $svc->download($order->fresh(), $this->manager);

        $this->assertStringContainsString('provisoire', $out['filename']);
        $this->assertStringStartsWith('%PDF', $out['bytes']);
        $this->assertNull($svc->archivedMandate($order->fresh()));
    }

    /** Le mandat d'un ordonnancement émis est archivé UNE SEULE FOIS (scellé) ; le tirage suivant est une COPIE. */
    public function test_mandate_archived_once_then_copy(): void
    {
        $svc = app(PaymentOrderDocumentService::class);
        $order = $this->issuedOrder(10_000_000);

        $first = $svc->download($order->fresh(), $this->manager);
        $this->assertStringStartsWith('%PDF', $first['bytes']);
        $this->assertStringEndsWith('.pdf', $first['filename']);
        $this->assertStringNotContainsString('copie', $first['filename']);

        $doc = $svc->archivedMandate($order->fresh());
        $this->assertNotNull($doc);
        $this->assertTrue((bool) $doc->legal_hold);

        $second = $svc->download($order->fresh(), $this->manager);
        $this->assertStringContainsString('copie', $second['filename']);
        // Pas de doublon d'archive : toujours un seul document scellé.
        $this->assertSame(1, Document::query()
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'PaymentOrder')->where('entity_id', $order->id))
            ->count());
    }

    /** Le bordereau en préparation est PROVISOIRE ; transmis, il est archivé une fois (immuable). */
    public function test_batch_slip_provisional_then_archived(): void
    {
        $doc = app(MandateBatchDocumentService::class);
        $trans = app(AccountingTransmissionService::class);
        $order = $this->issuedOrder(10_000_000);
        $batch = $trans->createBatch([$order->id], $this->ordonnateur->id);

        $prov = $doc->download($batch->fresh(), $this->manager);
        $this->assertStringContainsString('provisoire', $prov['filename']);
        $this->assertNull($doc->archivedSlip($batch->fresh()));

        $batch = $trans->transmit($batch->fresh(), $this->ordonnateur->id);
        $official = $doc->download($batch->fresh(), $this->manager);
        $this->assertStringStartsWith('%PDF', $official['bytes']);
        $this->assertNotNull($doc->archivedSlip($batch->fresh()));
    }

    /** La route du mandat renvoie un PDF (bout en bout) pour un ordonnancement du périmètre. */
    public function test_mandate_route_returns_pdf(): void
    {
        $order = $this->issuedOrder(10_000_000);

        $response = $this->actingAs($this->manager)
            ->get(route('depense.ordonnancements.mandat', $order));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }
}
