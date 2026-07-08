<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\SupplierInvoice;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\SupplierInvoiceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 4 « Liquidation » — Facture fournisseur & anti-doublon (unicité, contrôle formel, réutilisation).
 */
class LiquidationInvoiceTest extends TestCase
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
            'reference' => 'EB-L4-'.(++$this->seq),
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
            'reference' => 'CTR-L4-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        return $c->fresh();
    }

    /** Une facture fournie est enregistrée, liée à la liquidation et marquée liquidée. */
    public function test_invoice_registered_and_linked(): void
    {
        $c = $this->approvedCommitment(10_000_000);
        $liq = app(LiquidationService::class)->createFromCommitment($c, [
            'invoice_reference' => 'F-100', 'invoice_date' => '2026-07-01', 'gross_amount' => 10_000_000, 'reference' => 'LIQ-INV',
        ]);

        $invoice = SupplierInvoice::query()->where('reference', 'F-100')->first();
        $this->assertNotNull($invoice);
        $this->assertSame('liquidated', $invoice->status);
        $this->assertSame($invoice->id, $liq->supplier_invoice_id);
    }

    /** Une même facture (fournisseur + numéro + exercice) ne peut pas être réutilisée. */
    public function test_duplicate_invoice_is_blocked(): void
    {
        $c1 = $this->approvedCommitment(10_000_000);
        app(LiquidationService::class)->createFromCommitment($c1, ['invoice_reference' => 'F-DUP', 'gross_amount' => 10_000_000, 'reference' => 'LIQ-D1']);

        $c2 = $this->approvedCommitment(10_000_000); // même fournisseur FOUR-002, même exercice
        $this->expectException(ValidationException::class);
        app(LiquidationService::class)->createFromCommitment($c2, ['invoice_reference' => 'F-DUP', 'gross_amount' => 10_000_000, 'reference' => 'LIQ-D2']);
    }

    /** Contrôle formel : HT + TVA doivent être cohérents avec le TTC. */
    public function test_formal_control_ht_tva_ttc(): void
    {
        $c = $this->approvedCommitment(10_000_000);

        $this->expectException(ValidationException::class);
        app(SupplierInvoiceService::class)->register($c, [
            'invoice_reference' => 'F-BAD', 'amount_ht' => 100_000, 'taxes_amount' => 10_000, 'amount_ttc' => 200_000,
        ]);
    }

    /** Le numéro de facture est obligatoire. */
    public function test_invoice_number_required(): void
    {
        $c = $this->approvedCommitment(10_000_000);

        $this->expectException(ValidationException::class);
        app(SupplierInvoiceService::class)->register($c, ['invoice_reference' => '   ']);
    }

    /** Une facture annulée ne peut pas être réutilisée. */
    public function test_cancelled_invoice_cannot_be_reused(): void
    {
        $c = $this->approvedCommitment(10_000_000);
        $svc = app(SupplierInvoiceService::class);
        $invoice = $svc->register($c, ['invoice_reference' => 'F-CAN']);
        $svc->cancel($invoice);

        $this->expectException(ValidationException::class);
        $svc->register($c, ['invoice_reference' => 'F-CAN']);
    }
}
