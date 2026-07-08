<?php

namespace App\Livewire\Ordonnancements;

use App\Models\Exercise;
use App\Models\MandateBatch;
use App\Models\PaymentOrder;
use App\Services\Expenditure\AccountingTransmissionService;
use App\Services\Security\OrganizationScopeService;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Bordereaux de mandats & prise en charge comptable (Lot 6). L'écran matérialise la séparation
 * ordonnateur ≠ Agent comptable : l'ordonnateur constitue et transmet les bordereaux ; le comptable,
 * acteur distinct, accuse réception puis prend en charge (ou rejette) chaque mandat. Les listes sont
 * filtrées par périmètre organisationnel (anti-IDOR).
 */
#[Layout('layouts.app')]
#[Title('Bordereaux comptables — GESBUDEP')]
class Bordereaux extends Component
{
    use InteractsWithModalFeedback;

    /** @var array<int, string> */
    public array $selected = [];

    public bool $showRejectModal = false;

    public ?string $rejectOrderId = null;

    public string $rejectReason = '';

    public function mount(): void
    {
        $this->authorize('payment_orders.view');
    }

    /** Constitue un bordereau à partir des ordonnancements émis sélectionnés (ordonnateur). */
    public function createBatch(AccountingTransmissionService $service): void
    {
        $this->authorize('payment_orders.validate');
        $ids = $this->scopedOrderIds($this->selected);
        if (empty($ids)) {
            session()->flash('error', 'Sélectionnez au moins un ordonnancement émis de votre périmètre.');

            return;
        }
        $service->createBatch($ids, auth()->id());
        $this->reset('selected');
        session()->flash('success', 'Bordereau constitué.');
    }

    /** Transmet le bordereau à l'Agent comptable (ordonnateur). */
    public function transmit(string $batchId, AccountingTransmissionService $service): void
    {
        $this->authorize('payment_orders.validate');
        $service->transmit($this->scopedBatch($batchId), auth()->id());
        session()->flash('success', 'Bordereau transmis au comptable.');
    }

    /** Accuse réception du bordereau (comptable, distinct de l'ordonnateur). */
    public function acknowledge(string $batchId, AccountingTransmissionService $service): void
    {
        $this->authorize('payment_orders.take_charge');
        $service->acknowledge($this->scopedBatch($batchId), auth()->id());
        session()->flash('success', 'Réception du bordereau enregistrée.');
    }

    /** Prend en charge un ordonnancement reçu (comptable). */
    public function takeCharge(string $orderId, AccountingTransmissionService $service): void
    {
        $this->authorize('payment_orders.take_charge');
        $service->takeCharge($this->scopedOrder($orderId), auth()->id());
        session()->flash('success', 'Ordonnancement pris en charge.');
    }

    public function openReject(string $orderId): void
    {
        $this->authorize('payment_orders.take_charge');
        $this->clearModalFeedback();
        $this->rejectOrderId = $orderId;
        $this->rejectReason = '';
        $this->showRejectModal = true;
    }

    public function confirmReject(AccountingTransmissionService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('payment_orders.take_charge');
            $this->validate(['rejectReason' => 'required|string|min:3|max:2000'], ['rejectReason.required' => 'Un motif est obligatoire.']);
            $service->rejectByAccountant($this->scopedOrder((string) $this->rejectOrderId), auth()->id(), $this->rejectReason);
        }, 'Ordonnancement rejeté par le comptable.', 'showRejectModal', function () {
            $this->reset(['rejectOrderId', 'rejectReason']);
        });
    }

    /** @param  array<int, string>  $ids */
    private function scopedOrderIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        return app(OrganizationScopeService::class)
            ->scopePaymentOrders(PaymentOrder::query()->whereIn('id', $ids)->where('status', 'issued'))
            ->pluck('id')->all();
    }

    private function scopedOrder(string $id): PaymentOrder
    {
        return app(OrganizationScopeService::class)
            ->scopePaymentOrders(PaymentOrder::query())
            ->findOrFail($id);
    }

    private function scopedBatch(string $id): MandateBatch
    {
        // Périmètre : un bordereau est accessible si au moins une de ses lignes relève du périmètre.
        $query = MandateBatch::query()->whereKey($id);
        $ids = app(OrganizationScopeService::class)->organizationUnitIdsFor();
        if ($ids !== null) {
            $query->whereHas('items.paymentOrder', fn ($q) => app(OrganizationScopeService::class)->scopePaymentOrders($q));
        }

        return $query->firstOrFail();
    }

    public function render()
    {
        $exercise = Exercise::current();
        $scope = app(OrganizationScopeService::class);

        $issuedOrders = collect();
        $batches = collect();
        if ($exercise) {
            $oq = PaymentOrder::query()
                ->where('exercise_id', $exercise->id)
                ->where('status', 'issued')
                ->whereDoesntHave('batchItems.batch', fn ($q) => $q->whereNotIn('status', ['returned', 'closed']))
                ->with('liquidation.commitment.thirdParty');
            $scope->scopePaymentOrders($oq);
            $issuedOrders = $oq->latest()->limit(50)->get();

            $bq = MandateBatch::query()
                ->where('exercise_id', $exercise->id)
                ->with(['items.paymentOrder.liquidation.commitment.thirdParty', 'transmission'])
                ->latest();
            $ids = $scope->organizationUnitIdsFor();
            if ($ids !== null) {
                $bq->whereHas('items.paymentOrder', fn ($q) => $scope->scopePaymentOrders($q));
            }
            $batches = $bq->limit(30)->get();
        }

        return view('livewire.ordonnancements.bordereaux', [
            'exercise' => $exercise,
            'issuedOrders' => $issuedOrders,
            'batches' => $batches,
            'canOrder' => auth()->user()?->can('payment_orders.validate'),
            'canAccount' => auth()->user()?->can('payment_orders.take_charge'),
        ]);
    }
}
