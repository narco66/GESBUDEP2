<?php

namespace App\Livewire\Paiements;

use App\Models\Exercise;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\ThirdPartyBankAccount;
use App\Services\Expenditure\PaymentService;
use App\Services\Security\OrganizationScopeService;
use App\Support\ChainStats;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Paiements — GESBUDEP')]
class Index extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $typeFilter = '';

    public string $methodFilter = '';

    public bool $showModal = false;

    /** Libellés des types de paiement (colonne + filtre). */
    public const TYPE_LABELS = [
        'total' => 'Total', 'partial' => 'Partiel', 'definitive' => 'Définitif', 'balance' => 'Solde',
        'advance' => 'Avance', 'withholding' => 'Retenue', 'reversal' => 'Reversement',
        'regularization' => 'Régularisation', 'collective' => 'Collectif',
    ];

    public ?string $payment_order_id = null;

    public string $amount = '';

    public string $payment_date = '';

    public string $bank_reference = '';

    public ?string $third_party_bank_account_id = null;

    public function mount(): void
    {
        $this->authorize('payments.view');
        $this->payment_date = now()->toDateString();
    }

    /** Un changement de filtre ramène à la première page. */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'statusFilter', 'typeFilter', 'methodFilter'], true)) {
            $this->resetPage();
        }
    }

    /** Réinitialise l'ensemble des filtres de la liste. */
    public function resetFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'typeFilter', 'methodFilter']);
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorize('payments.create');
        $this->clearModalFeedback();
        $this->reset(['payment_order_id', 'amount', 'bank_reference', 'third_party_bank_account_id']);
        $this->payment_date = now()->toDateString();
        $this->showModal = true;
    }

    public function save(PaymentService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('payments.create');

            $data = $this->validate([
                'payment_order_id' => 'required|uuid|exists:payment_orders,id',
                'amount' => 'required|numeric|min:1',
                'payment_date' => 'required|date',
                'bank_reference' => 'nullable|string|max:60',
                'third_party_bank_account_id' => 'nullable|uuid|exists:third_party_bank_accounts,id',
            ]);

            $order = app(OrganizationScopeService::class)
                ->scopePaymentOrders(PaymentOrder::query()->with('exercise'))
                ->findOrFail($data['payment_order_id']);
            $service->execute($order, $data, auth()->id());
        }, 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->reset(['payment_order_id', 'amount', 'bank_reference', 'third_party_bank_account_id']);
        });
    }

    public function reconcile(string $id, PaymentService $service): void
    {
        $this->authorize('payments.reconcile');
        // Périmètre organisationnel : un paiement hors périmètre est inaccessible (anti-IDOR).
        $payment = app(OrganizationScopeService::class)
            ->scopePayments(Payment::query())
            ->findOrFail($id);
        $service->reconcile($payment);
        session()->flash('success', 'Paiement rapproché.');
    }

    public function render()
    {
        $exercise = Exercise::current();

        $payments = collect();
        if ($exercise) {
            $query = Payment::query()
                ->where('exercise_id', $exercise->id)
                ->with(['paymentOrder.liquidation.commitment.thirdParty']);

            // Périmètre organisationnel : ne lister que les paiements accessibles (anti-IDOR).
            app(OrganizationScopeService::class)->scopePayments($query);

            if ($this->search) {
                $term = "%{$this->search}%";
                $query->where(function ($q) use ($term) {
                    $q->where('reference', 'like', $term)
                        ->orWhere('bank_reference', 'like', $term)
                        ->orWhereHas('paymentOrder', fn ($o) => $o->where('reference', 'like', $term));
                });
            }

            if ($this->statusFilter) {
                $query->where('status', $this->statusFilter);
            }

            if ($this->typeFilter) {
                $query->where('payment_type', $this->typeFilter);
            }

            if ($this->methodFilter) {
                $query->where('payment_method', $this->methodFilter);
            }

            $payments = $query->latest()->paginate(12);
        }

        // Ordonnancements payables du périmètre : émis ou pris en charge, non totalement payés.
        $issuedOrders = collect();
        if ($exercise) {
            $ordersQuery = PaymentOrder::query()
                ->where('exercise_id', $exercise->id)
                ->whereIn('status', ['issued', 'taken_charge'])
                ->whereRaw('net_amount > COALESCE((select sum(amount) from payments where payments.payment_order_id = payment_orders.id and payments.deleted_at is null and payments.status in (?, ?, ?, ?, ?, ?, ?, ?, ?)), 0)',
                    ['executed', 'partially_executed', 'in_accounting', 'accounted', 'in_reconciliation', 'reconciled', 'partially_paid', 'fully_paid', 'paid'])
                ->with(['liquidation.commitment.thirdParty'])
                ->orderBy('reference');
            app(OrganizationScopeService::class)->scopePaymentOrders($ordersQuery);
            $issuedOrders = $ordersQuery->get();
        }

        $bankAccounts = ThirdPartyBankAccount::query()
            ->where('status', 'active')
            ->with('thirdParty')
            ->orderBy('bank_name')
            ->get();

        // Agrégats d'affichage (lecture seule) — voir App\Support\ChainStats.
        $stats = ['total' => 0, 'ok' => 0, 'pending' => 0, 'rejected' => 0, 'amount' => 0.0, 'rate' => 0.0, 'dist' => []];
        $synthesis = [];
        if ($exercise) {
            $statBase = Payment::query()->where('exercise_id', $exercise->id);
            app(OrganizationScopeService::class)->scopePayments($statBase);
            $stats = ChainStats::compute($statBase, 'amount', ['executed', 'reconciled', 'paid'], ['pending', 'draft'], ['rejected', 'cancelled', 'rejected_by_bank']);
            $synthesis = $this->buildSynthesis($exercise->id);
        }

        return view('livewire.paiements.index', [
            'exercise' => $exercise,
            'stats' => $stats,
            'synthesis' => $synthesis,
            'typeLabels' => self::TYPE_LABELS,
            'statusChart' => ChainStats::chart($stats['dist']),
            'payments' => $payments,
            'issuedOrders' => $issuedOrders,
            'bankAccounts' => $bankAccounts,
        ]);
    }

    /**
     * Bandeau de synthèse par étape du circuit de paiement (comptages + montants), du périmètre courant.
     *
     * @return array<int, array{key:string,label:string,count:int,amount:float,color:string,icon:string}>
     */
    private function buildSynthesis(string $exerciseId): array
    {
        $base = Payment::query()->where('exercise_id', $exerciseId);
        app(OrganizationScopeService::class)->scopePayments($base);
        $rows = $base->selectRaw('status, count(*) as c, coalesce(sum(amount), 0) as a')
            ->groupBy('status')->get()->keyBy('status');

        $stage = fn (array $statuses) => [
            'count' => (int) collect($statuses)->sum(fn ($s) => (int) ($rows[$s]->c ?? 0)),
            'amount' => (float) collect($statuses)->sum(fn ($s) => (float) ($rows[$s]->a ?? 0)),
        ];

        $stages = [
            ['key' => 'to_prepare', 'label' => 'À préparer', 'color' => 'gray', 'icon' => 'document',
                'statuses' => ['draft', 'in_preparation', 'pending', 'returned', 'incomplete']],
            ['key' => 'in_control', 'label' => 'En contrôle / trésorerie', 'color' => 'warning', 'icon' => 'clock',
                'statuses' => ['submitted', 'in_validation', 'beneficiary_control', 'fraud_control', 'awaiting_treasury', 'scheduled', 'accounting_control']],
            ['key' => 'signed', 'label' => 'Validé / signé', 'color' => 'primary', 'icon' => 'pencil',
                'statuses' => ['validated', 'in_signature', 'signed', 'ready_to_transmit']],
            ['key' => 'transit', 'label' => 'Transmis banque', 'color' => 'teal', 'icon' => 'paper-airplane',
                'statuses' => ['transmitted', 'received_by_bank', 'in_bank_processing']],
            ['key' => 'paid', 'label' => 'Exécutés / payés', 'color' => 'success', 'icon' => 'wallet',
                'statuses' => ['executed', 'partially_executed', 'reconciled', 'partially_paid', 'fully_paid', 'paid', 'accounted']],
            ['key' => 'rejected', 'label' => 'Rejetés / annulés', 'color' => 'danger', 'icon' => 'x-circle',
                'statuses' => ['rejected', 'rejected_by_bank', 'to_regularize', 'suspended', 'cancelled']],
        ];

        return array_map(fn ($s) => array_merge(
            ['key' => $s['key'], 'label' => $s['label'], 'color' => $s['color'], 'icon' => $s['icon']],
            $stage($s['statuses']),
        ), $stages);
    }
}
