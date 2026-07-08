<?php

namespace App\Livewire\Ordonnancements;

use App\Models\PaymentOrder;
use App\Services\Expenditure\OrdonnateurDelegationService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Security\OrganizationScopeService;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Fiche ordonnancement — GESBUDEP')]
class Wizard extends Component
{
    use InteractsWithModalFeedback;

    public PaymentOrder $order;

    // Modale de saisie du motif (retour / rejet / refus de visa / suspension).
    public bool $showReasonModal = false;

    public string $reasonAction = '';

    public string $reasonText = '';

    // Modale de rectification (Lot 4).
    public bool $showRectifyModal = false;

    public string $rectify_reason = '';

    public ?string $rectify_amount = null;

    public function mount(PaymentOrder $order): void
    {
        $this->authorize('payment_orders.view');

        // Périmètre organisationnel : un ordonnancement hors périmètre est inaccessible (anti-IDOR).
        $inScope = app(OrganizationScopeService::class)
            ->scopePaymentOrders(PaymentOrder::query())
            ->whereKey($order->getKey())
            ->exists();
        abort_unless($inScope, 404);

        $this->order = $order->load(['liquidation.commitment.thirdParty', 'exercise']);
    }

    public function submit(PaymentOrderService $service): void
    {
        $this->authorize('payment_orders.create');
        $service->submit($this->order, auth()->id());
        $this->refreshOrder();
        session()->flash('success', 'Ordonnancement soumis au contrôle.');
    }

    public function approve(PaymentOrderService $service): void
    {
        $this->authorize('payment_orders.validate');
        $service->approve($this->order, auth()->id());
        $this->refreshOrder();
        session()->flash('success', 'Ordonnancement approuvé.');
    }

    /** Signature du mandat par l'ordonnateur (contrôle du référentiel de délégations). */
    public function sign(PaymentOrderService $service): void
    {
        $this->authorize('payment_orders.validate');
        $service->sign($this->order, auth()->id());
        $this->refreshOrder();
        session()->flash('success', 'Mandat signé — ordonnancement prêt à l\'émission.');
    }

    public function emit(PaymentOrderService $service): void
    {
        $this->authorize('payment_orders.validate');
        $service->emit($this->order, auth()->id());
        $this->refreshOrder();
        session()->flash('success', 'Ordre de paiement émis.');
    }

    public function openReason(string $action): void
    {
        abort_unless(in_array($action, ['return', 'reject', 'refuse', 'suspend'], true), 400);
        $this->authorize('payment_orders.validate');
        $this->clearModalFeedback();
        $this->reasonAction = $action;
        $this->reasonText = '';
        $this->showReasonModal = true;
    }

    public function confirmReason(PaymentOrderService $service): void
    {
        $message = [
            'return' => 'Ordonnancement retourné au gestionnaire pour correction.',
            'reject' => 'Ordonnancement rejeté.',
            'refuse' => 'Visa refusé.',
            'suspend' => 'Ordonnancement suspendu.',
        ][$this->reasonAction] ?? 'Modification enregistrée avec succès.';
        $terminal = in_array($this->reasonAction, ['reject', 'refuse'], true);

        $this->handleModalAction(function () use ($service) {
            $this->authorize('payment_orders.validate');
            abort_unless(in_array($this->reasonAction, ['return', 'reject', 'refuse', 'suspend'], true), 400);

            $this->validate(
                ['reasonText' => 'required|string|min:3|max:2000'],
                ['reasonText.required' => 'Un motif est obligatoire.'],
            );

            match ($this->reasonAction) {
                'return' => $service->returnForCorrection($this->order, auth()->id(), $this->reasonText),
                'reject' => $service->reject($this->order, $this->reasonText, auth()->id()),
                'refuse' => $service->refuseVisa($this->order, auth()->id(), $this->reasonText),
                'suspend' => $service->suspend($this->order, auth()->id(), $this->reasonText),
                default => null,
            };
        }, $message, 'showReasonModal', function () use ($terminal) {
            $this->reset(['reasonAction', 'reasonText']);

            if ($terminal) {
                $this->redirect(route('depense.ordonnancements'), navigate: true);

                return;
            }
            $this->refreshOrder();
        });
    }

    /** Marque l'ordonnancement définitif et clôt le cycle d'ordonnancement de la liquidation. */
    public function markDefinitive(PaymentOrderService $service): void
    {
        $this->authorize('payment_orders.validate');
        $service->markDefinitive($this->order, auth()->id());
        $this->refreshOrder();
        session()->flash('success', 'Ordonnancement marqué définitif — cycle clôturé.');
    }

    public function openRectify(): void
    {
        $this->authorize('payment_orders.validate');
        $this->clearModalFeedback();
        $this->rectify_reason = '';
        $this->rectify_amount = (string) (float) $this->order->ordered_amount;
        $this->showRectifyModal = true;
    }

    public function confirmRectify(PaymentOrderService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('payment_orders.validate');
            $data = $this->validate([
                'rectify_reason' => 'required|string|min:3|max:2000',
                'rectify_amount' => 'required|numeric|min:1',
            ]);

            return $service->rectify($this->order, ['reason' => $data['rectify_reason'], 'ordered_amount' => (float) $data['rectify_amount']], auth()->id());
        }, 'Ordonnancement rectifié avec succès.', 'showRectifyModal', function ($new) {
            $this->redirect(route('depense.ordonnancements.show', $new), navigate: true);
        });
    }

    /** Réémet un ordonnancement retourné/rejeté/annulé (nouvelle version rattachée). */
    public function reissue(PaymentOrderService $service): void
    {
        $this->authorize('payment_orders.validate');
        $new = $service->reissue($this->order, 'Réémission suite à retour/rejet', auth()->id());
        session()->flash('success', 'Ordonnancement réémis : nouvelle version '.$new->reference.'.');
        $this->redirect(route('depense.ordonnancements.show', $new), navigate: true);
    }

    private function refreshOrder(): void
    {
        $this->order->refresh();
        $this->order->load(['liquidation.commitment.thirdParty', 'exercise', 'mandate.signatory', 'mandate.delegation']);
    }

    public function render(PaymentOrderService $service, OrdonnateurDelegationService $delegations)
    {
        // Anomalies de délégation évaluées uniquement tant que la signature est pertinente (approuvé).
        $delegationIssues = in_array($this->order->status, ['approved', 'visa_granted', 'in_approval'], true)
            ? $delegations->issues(auth()->id(), $this->order)
            : [];

        return view('livewire.ordonnancements.wizard', [
            'withholdings' => $this->order->withholdings()->get(),
            'beneficiaryIssues' => $service->beneficiaryIssues($this->order),
            'mandate' => $this->order->mandate,
            'delegationIssues' => $delegationIssues,
        ]);
    }
}
