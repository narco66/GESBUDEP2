<?php

namespace App\Livewire\Paiements;

use App\Models\Payment;
use App\Services\Expenditure\PaymentService;
use App\Services\Security\OrganizationScopeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Fiche paiement — GESBUDEP')]
class Wizard extends Component
{
    public Payment $payment;

    public function mount(Payment $payment): void
    {
        $this->authorize('payments.view');

        // Périmètre organisationnel : un paiement hors périmètre est inaccessible (anti-IDOR).
        $inScope = app(OrganizationScopeService::class)
            ->scopePayments(Payment::query())
            ->whereKey($payment->getKey())
            ->exists();
        abort_unless($inScope, 404);

        $this->payment = $payment->load([
            'paymentOrder.liquidation.commitment.thirdParty',
            'bankAccount.thirdParty',
            'exercise',
        ]);
    }

    public function reconcile(PaymentService $service): void
    {
        $this->authorize('payments.reconcile');
        $service->reconcile($this->payment);
        $this->payment->refresh();
        session()->flash('success', 'Paiement rapproché.');
    }

    public function render()
    {
        return view('livewire.paiements.wizard');
    }
}
