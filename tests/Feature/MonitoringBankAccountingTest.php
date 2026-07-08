<?php

namespace Tests\Feature;

use App\Livewire\Monitoring\ReconciliationIndex;
use App\Models\Exercise;
use App\Models\PapItem;
use App\Models\Payment;
use App\Models\ReconciliationDifference;
use App\Models\User;
use App\Services\Monitoring\AccountingReconciliationService;
use App\Services\Monitoring\BankStatementReconciliationService;
use App\Services\Monitoring\BudgetReconciliationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Module « Rapprochement » — Lot 5 : bancaire (relevés persistés + matching + écarts), comptable
 * (paiement↔écriture), budgétaire/PAP (dépassements), et écran consolidé.
 */
class MonitoringBankAccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    private function payment(string $bankRef, float $amount, string $status = 'reconciled'): Payment
    {
        $payment = Payment::query()->firstOrFail()->replicate();
        $payment->reference = 'PAY-'.uniqid();
        $payment->bank_reference = $bankRef;
        $payment->amount = $amount;
        $payment->status = $status;
        $payment->save();

        return $payment;
    }

    /** Import d'un relevé, matching et détection des écarts bancaires (§17). */
    public function test_bank_statement_reconciliation(): void
    {
        $this->payment('BNK-REC-1', 500);
        $service = app(BankStatementReconciliationService::class);

        $statement = $service->importStatement(
            ['bank_name' => 'Banque Test', 'source' => 'mock'],
            [
                ['bank_reference' => 'BNK-REC-1', 'amount' => -500, 'direction' => 'debit', 'label' => 'Correspondant'],
                ['bank_reference' => 'BNK-REC-1', 'amount' => -450, 'direction' => 'debit', 'label' => 'Montant différent'],
                ['bank_reference' => 'INCONNU-9', 'amount' => -999, 'direction' => 'debit', 'label' => 'Débit sans ordre'],
            ],
            $this->admin->id,
        );

        $this->assertStringStartsWith('REL-', $statement->reference);
        $this->assertSame(3, $statement->movements()->count());

        $result = $service->reconcile($statement->fresh('movements'));

        $this->assertSame(1, $result['matched']);
        $this->assertSame(1, $result['discrepancy']);
        $this->assertSame(1, $result['unmatched']);
        $this->assertSame('reconciled', $statement->fresh()->status);

        $this->assertTrue(ReconciliationDifference::query()->where('reconciliation_type', 'payment_bank')->where('difference_kind', 'amount_gap')->exists());
        $this->assertTrue(ReconciliationDifference::query()->where('reconciliation_type', 'payment_bank')->where('difference_kind', 'orphan')->exists());
    }

    /** Un paiement exécuté sans écriture comptable produit un écart (§18). */
    public function test_accounting_missing_entry(): void
    {
        $payment = $this->payment('BNK-ACC-1', 700, 'executed');

        $gaps = app(AccountingReconciliationService::class)->paymentAccounting(Exercise::current());

        $this->assertNotEmpty($gaps);
        $this->assertDatabaseHas('reconciliation_differences', [
            'reconciliation_type' => 'payment_accounting',
            'left_id' => $payment->id,
            'difference_kind' => 'missing_downstream',
        ]);
    }

    /** Une activité PAP dont le réalisé dépasse le prévu produit un écart PAP↔budget (§20). */
    public function test_pap_budget_overrun(): void
    {
        $item = PapItem::query()->firstOrFail();
        $item->update(['planned_cost' => 1000, 'actual_cost' => 1500]);

        $gaps = app(BudgetReconciliationService::class)->papBudget(Exercise::current());

        $this->assertNotEmpty($gaps);
        $this->assertDatabaseHas('reconciliation_differences', [
            'reconciliation_type' => 'pap_budget',
            'left_id' => $item->id,
            'difference_kind' => 'over_amount',
        ]);
    }

    /** L'écran « Lancer » exécute chaîne + comptable + budgétaire + bancaire sans erreur. */
    public function test_screen_run_covers_all_engines(): void
    {
        $this->payment('BNK-RUN-1', 300, 'executed');
        PapItem::query()->firstOrFail()->update(['planned_cost' => 100, 'actual_cost' => 250]);

        Livewire::actingAs($this->admin)
            ->test(ReconciliationIndex::class)
            ->call('run')
            ->assertHasNoErrors();

        $this->assertGreaterThan(0, ReconciliationDifference::query()->count());
    }
}
