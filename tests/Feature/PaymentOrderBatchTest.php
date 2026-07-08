<?php

namespace Tests\Feature;

use App\Livewire\Ordonnancements\Bordereaux;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\MandateBatch;
use App\Models\OrganizationUnit;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Models\UserAssignment;
use App\Services\Expenditure\AccountingTransmissionService;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 6 « Ordonnancement » — Bordereau + transmission + prise en charge comptable, avec la
 * séparation ordonnateur ≠ Agent comptable.
 */
class PaymentOrderBatchTest extends TestCase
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
            'reference' => 'EB-O6-'.(++$this->seq),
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
            'reference' => 'CTR-O6-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-O6'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Un bordereau regroupe des ordonnancements émis (total + nombre + lignes en attente). */
    public function test_create_batch_groups_issued_orders(): void
    {
        $svc = app(AccountingTransmissionService::class);
        $o1 = $this->issuedOrder(10_000_000);
        $o2 = $this->issuedOrder(6_000_000);

        $batch = $svc->createBatch([$o1->id, $o2->id], $this->ordonnateur->id);

        $this->assertSame('draft', $batch->status);
        $this->assertSame(2, (int) $batch->items_count);
        $this->assertEqualsWithDelta(16_000_000, (float) $batch->total_amount, 0.01);
        $this->assertSame(2, $batch->items()->where('status', 'pending')->count());
    }

    /** Un ordonnancement non émis ne peut pas être mis au bordereau. */
    public function test_create_batch_rejects_non_issued(): void
    {
        $svc = app(AccountingTransmissionService::class);
        $liq = $this->validatedLiquidation(10_000_000);
        $draft = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id);

        $this->expectException(ValidationException::class);
        $svc->createBatch([$draft->id], $this->ordonnateur->id);
    }

    /** La transmission crée l'acte de transmission et fait passer les ordonnancements « émis → transmis ». */
    public function test_transmit_sets_orders_transmitted(): void
    {
        $svc = app(AccountingTransmissionService::class);
        $order = $this->issuedOrder(10_000_000);
        $batch = $svc->createBatch([$order->id], $this->ordonnateur->id);

        $batch = $svc->transmit($batch->fresh(), $this->ordonnateur->id);

        $this->assertSame('transmitted', $batch->status);
        $this->assertSame('sent', $batch->transmissions()->value('status'));
        $this->assertSame('transmitted', $order->fresh()->status);
    }

    /** L'accusé de réception est réservé au comptable (≠ ordonnateur qui a transmis) et passe l'ordre à « reçu ». */
    public function test_acknowledge_enforces_sod_and_marks_received(): void
    {
        $svc = app(AccountingTransmissionService::class);
        $order = $this->issuedOrder(10_000_000);
        $batch = $svc->transmit($svc->createBatch([$order->id], $this->ordonnateur->id)->fresh(), $this->ordonnateur->id);

        // SoD : l'ordonnateur transmetteur ne peut pas accuser réception.
        try {
            $svc->acknowledge($batch->fresh(), $this->ordonnateur->id);
            $this->fail('La réception par le transmetteur aurait dû être bloquée (SoD).');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sod', $e->errors());
        }

        $batch = $svc->acknowledge($batch->fresh(), $this->accountant->id);
        $this->assertSame('acknowledged', $batch->status);
        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame('acknowledged', $batch->transmissions()->value('status'));
    }

    /** La prise en charge comptable rend l'ordonnancement payable ; la décision est immuable. */
    public function test_take_charge_makes_payable_and_is_immutable(): void
    {
        $svc = app(AccountingTransmissionService::class);
        $order = $this->issuedOrder(10_000_000);
        $batch = $svc->transmit($svc->createBatch([$order->id], $this->ordonnateur->id)->fresh(), $this->ordonnateur->id);
        $svc->acknowledge($batch->fresh(), $this->accountant->id);

        $acceptance = $svc->takeCharge($order->fresh(), $this->accountant->id);

        $this->assertSame('taken_charge', $order->fresh()->status);
        $this->assertSame('taken_charge', $acceptance->decision);
        $this->assertSame('taken_charge', MandateBatch::query()->find($batch->id)->status);

        // Payable après prise en charge (le payeur ≠ émetteur).
        $payment = app(PaymentService::class)->execute($order->fresh(), ['amount' => 10_000_000], $this->manager->id);
        $this->assertSame('executed', $payment->status);

        // Immuabilité de la décision comptable.
        $this->expectException(\RuntimeException::class);
        $acceptance->update(['amount' => 1]);
    }

    /** SoD structurante : l'ordonnateur du dossier ne peut pas en assurer la prise en charge comptable. */
    public function test_take_charge_blocks_ordonnateur(): void
    {
        $svc = app(AccountingTransmissionService::class);
        $order = $this->issuedOrder(10_000_000);
        $batch = $svc->transmit($svc->createBatch([$order->id], $this->ordonnateur->id)->fresh(), $this->ordonnateur->id);
        $svc->acknowledge($batch->fresh(), $this->accountant->id);

        $this->expectException(ValidationException::class);
        $svc->takeCharge($order->fresh(), $this->ordonnateur->id);
    }

    /** Le rejet comptable exige un motif, passe l'ordre en « rejeté par le comptable » et consolide le bordereau. */
    public function test_reject_by_accountant_requires_reason(): void
    {
        $svc = app(AccountingTransmissionService::class);
        $order = $this->issuedOrder(10_000_000);
        $batch = $svc->transmit($svc->createBatch([$order->id], $this->ordonnateur->id)->fresh(), $this->ordonnateur->id);
        $svc->acknowledge($batch->fresh(), $this->accountant->id);

        try {
            $svc->rejectByAccountant($order->fresh(), $this->accountant->id, '');
            $this->fail('Le rejet sans motif aurait dû être bloqué.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $svc->rejectByAccountant($order->fresh(), $this->accountant->id, 'Imputation erronée');
        $this->assertSame('rejected_by_accountant', $order->fresh()->status);
        $this->assertSame('returned', MandateBatch::query()->find($batch->id)->status);
    }

    /** Un bordereau mixte (une prise en charge + un rejet) est « partiellement pris en charge ». */
    public function test_partial_batch_rollup(): void
    {
        $svc = app(AccountingTransmissionService::class);
        $o1 = $this->issuedOrder(10_000_000);
        $o2 = $this->issuedOrder(6_000_000);
        $batch = $svc->transmit($svc->createBatch([$o1->id, $o2->id], $this->ordonnateur->id)->fresh(), $this->ordonnateur->id);
        $svc->acknowledge($batch->fresh(), $this->accountant->id);

        $svc->takeCharge($o1->fresh(), $this->accountant->id);
        $svc->rejectByAccountant($o2->fresh(), $this->accountant->id, 'Pièce manquante');

        $this->assertSame('partially_taken_charge', MandateBatch::query()->find($batch->id)->status);
    }

    /** L'écran Bordereaux se rend et le comptable peut prendre en charge via l'interface. */
    public function test_bordereaux_screen_renders_and_takes_charge(): void
    {
        $svc = app(AccountingTransmissionService::class);
        // Le comptable (rôle non global) doit couvrir le périmètre de la dépense pour agir via l'écran.
        UserAssignment::query()->updateOrCreate(
            ['user_id' => $this->accountant->id, 'organization_unit_id' => $this->org->id],
            ['start_date' => now()->toDateString(), 'is_primary' => false, 'status' => 'active'],
        );
        $order = $this->issuedOrder(10_000_000);
        $batch = $svc->transmit($svc->createBatch([$order->id], $this->ordonnateur->id)->fresh(), $this->ordonnateur->id);
        $svc->acknowledge($batch->fresh(), $this->accountant->id);

        Livewire::actingAs($this->accountant)
            ->test(Bordereaux::class)
            ->assertOk()
            ->assertSee($batch->reference)
            ->call('takeCharge', $order->id)
            ->assertHasNoErrors();

        $this->assertSame('taken_charge', $order->fresh()->status);
    }
}
