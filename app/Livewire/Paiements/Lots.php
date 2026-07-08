<?php

namespace App\Livewire\Paiements;

use App\Models\Exercise;
use App\Models\PayerAccount;
use App\Models\Payment;
use App\Models\PaymentBatch;
use App\Services\Expenditure\PaymentBatchService;
use App\Services\Security\OrganizationScopeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Lots de paiement (Lot 7) : l'écran regroupe les paiements validés, les fait signer/co-signer par un
 * signataire bancaire habilité, puis les transmet à la banque et confirme leur exécution. Toutes les
 * listes sont filtrées par périmètre organisationnel (anti-IDOR).
 */
#[Layout('layouts.app')]
#[Title('Lots de paiement — GESBUDEP')]
class Lots extends Component
{
    /** @var array<int, string> */
    public array $selected = [];

    public ?string $payer_account_id = null;

    public function mount(): void
    {
        $this->authorize('payments.view');
    }

    public function createBatch(PaymentBatchService $service): void
    {
        $this->authorize('payments.create');
        $this->validate(['payer_account_id' => 'required|uuid|exists:payer_accounts,id']);

        $ids = app(OrganizationScopeService::class)
            ->scopePayments(Payment::query()->whereIn('id', $this->selected)->where('status', 'validated'))
            ->pluck('id')->all();
        if (empty($ids)) {
            session()->flash('error', 'Sélectionnez au moins un paiement validé de votre périmètre.');

            return;
        }
        $service->createBatch($ids, $this->payer_account_id, auth()->id());
        $this->reset('selected');
        session()->flash('success', 'Lot de paiement constitué.');
    }

    public function sign(string $batchId, PaymentBatchService $service): void
    {
        $this->authorize('payments.create');
        $service->sign($this->scopedBatch($batchId), auth()->id());
        session()->flash('success', 'Signature enregistrée.');
    }

    public function transmit(string $batchId, PaymentBatchService $service): void
    {
        $this->authorize('payments.create');
        $service->transmit($this->scopedBatch($batchId), auth()->id());
        session()->flash('success', 'Lot transmis à la banque.');
    }

    public function confirm(string $batchId, PaymentBatchService $service): void
    {
        $this->authorize('payments.create');
        $service->confirmExecution($this->scopedBatch($batchId), auth()->id());
        session()->flash('success', 'Exécution du lot confirmée.');
    }

    private function scopedBatch(string $id): PaymentBatch
    {
        $scope = app(OrganizationScopeService::class);
        $query = PaymentBatch::query()->whereKey($id);
        if ($scope->organizationUnitIdsFor() !== null) {
            $query->whereHas('items.payment', fn ($q) => $scope->scopePayments($q));
        }

        return $query->firstOrFail();
    }

    public function render()
    {
        $exercise = Exercise::current();
        $scope = app(OrganizationScopeService::class);

        $validatedPayments = collect();
        $batches = collect();
        if ($exercise) {
            $pq = Payment::query()
                ->where('exercise_id', $exercise->id)
                ->where('status', 'validated')
                ->whereNull('batch_id')
                ->with('paymentOrder.liquidation.commitment.thirdParty');
            $scope->scopePayments($pq);
            $validatedPayments = $pq->latest()->limit(50)->get();

            $bq = PaymentBatch::query()
                ->where('exercise_id', $exercise->id)
                ->with(['items.payment', 'payerAccount', 'signatures'])
                ->latest();
            if ($scope->organizationUnitIdsFor() !== null) {
                $bq->whereHas('items.payment', fn ($q) => $scope->scopePayments($q));
            }
            $batches = $bq->limit(30)->get();
        }

        return view('livewire.paiements.lots', [
            'exercise' => $exercise,
            'validatedPayments' => $validatedPayments,
            'batches' => $batches,
            'payerAccounts' => PayerAccount::query()->where('status', 'active')->orderBy('label')->get(),
        ]);
    }
}
