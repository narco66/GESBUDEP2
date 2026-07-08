<?php

namespace Database\Seeders;

use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\ThirdParty;
use App\Models\ThirdPartyBankAccount;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use Illuminate\Database\Seeder;

class ExpenditureSettlementSeeder extends Seeder
{
    public function run(): void
    {
        $exercise = Exercise::current();
        $xaf = Currency::query()->where('code', 'XAF')->first();
        $admin = User::query()->where('username', 'nodoua')->first();
        // Contrôleur distinct (séparation des fonctions) pour le visa et l'émission ; sinon l'admin.
        $controller = User::query()->where('username', 'cfinancier')->first() ?? $admin;

        if (! $exercise || ! $xaf || ! $admin) {
            return;
        }

        $supplier = ThirdParty::query()->where('code', 'FOUR-002')->first();
        if ($supplier && ! $supplier->bankAccounts()->exists()) {
            ThirdPartyBankAccount::query()->create([
                'third_party_id' => $supplier->id,
                'bank_name' => 'BICEC Cameroun',
                'iban_or_account' => 'CM21 10002 05200 12345678901 02',
                'currency_id' => $xaf->id,
                'is_primary' => true,
                'status' => 'active',
            ]);
        }

        $commitment = Commitment::query()->where('reference', 'ENG-2026-0001')->first();
        if (! $commitment) {
            return;
        }

        $commitmentService = app(CommitmentService::class);
        if ($commitment->status === 'reserved') {
            $contract = Contract::query()->updateOrCreate(
                ['exercise_id' => $exercise->id, 'reference' => 'CTR-2026-0001'],
                [
                    'third_party_id' => $commitment->third_party_id,
                    'title' => 'Marché prestations logistiques missions médiation',
                    'amount' => $commitment->total_amount,
                    'currency_id' => $xaf->id,
                    'signed_at' => now()->subDays(10)->toDateString(),
                    'created_by' => $admin->id,
                ]
            );
            $commitmentService->recordLegal($commitment->fresh(), $contract->id, $admin->id);
            $commitment->refresh();
            $commitmentService->recordAccounting($commitment, $admin->id);
            $commitment->refresh();
            $commitmentService->approve($commitment, $controller->id);
            $commitment->refresh();
        }

        $liquidationService = app(LiquidationService::class);
        $orderService = app(PaymentOrderService::class);
        $paymentService = app(PaymentService::class);

        if (! Liquidation::query()->where('reference', 'LIQ-2026-0001')->exists()) {
            $liq = $liquidationService->createFromCommitment($commitment, [
                'reference' => 'LIQ-2026-0001',
                'invoice_reference' => 'FAC-GLCA-2026-0142',
                'invoice_date' => now()->subDays(5)->toDateString(),
                'gross_amount' => 12700000,
                'deductions_amount' => 0,
            ]);
            $liquidationService->validate($liq);

            $order = $orderService->createFromLiquidation($liq->fresh(), $admin->id);
            $order->update(['reference' => 'ORD-2026-0001']);
            $orderService->emit($order->fresh(), $controller->id);

            $payment = $paymentService->execute($order->fresh(), [
                'reference' => 'PAY-2026-0001',
                'amount' => 12700000,
                'payment_date' => now()->subDays(2)->toDateString(),
                'bank_reference' => 'VIR-BICEC-20260228',
                'third_party_bank_account_id' => $supplier?->bankAccounts()->first()?->id,
            ], $admin->id);

            $paymentService->reconcile($payment);
        }
    }
}
