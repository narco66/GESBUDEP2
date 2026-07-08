<?php

namespace App\Livewire\Ordonnancements;

use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\PaymentOrder;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Security\OrganizationScopeService;
use App\Support\ChainStats;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Ordonnancements — GESBUDEP')]
class Index extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $typeFilter = '';

    public bool $showModal = false;

    public ?string $liquidation_id = null;

    /** Libellés des types d'ordonnancement (colonne + filtre). */
    public const ORDER_TYPES = [
        'unique' => 'Unique',
        'partial' => 'Partiel',
        'definitive' => 'Définitif',
        'rectificative' => 'Rectificatif',
        'reissue' => 'Réémission',
    ];

    public function mount(): void
    {
        $this->authorize('payment_orders.view');
    }

    /** Un changement de filtre ramène à la première page (évite une page vide hors périmètre du filtre). */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'statusFilter', 'typeFilter'], true)) {
            $this->resetPage();
        }
    }

    /** Réinitialise l'ensemble des filtres de la liste. */
    public function resetFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'typeFilter']);
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorize('payment_orders.create');
        $this->clearModalFeedback();
        $this->reset(['liquidation_id']);
        $this->showModal = true;
    }

    public function save(PaymentOrderService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('payment_orders.create');

            $data = $this->validate([
                'liquidation_id' => 'required|uuid|exists:liquidations,id',
            ]);

            $liquidation = app(OrganizationScopeService::class)
                ->scopeLiquidations(Liquidation::query()->with('exercise'))
                ->findOrFail($data['liquidation_id']);
            $service->createFromLiquidation($liquidation, auth()->id());
        }, 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->reset(['liquidation_id']);
        });
    }

    public function emit(string $id, PaymentOrderService $service): void
    {
        $this->authorize('payment_orders.validate');
        $service->emit($this->scopedOrder($id), auth()->id());
        session()->flash('success', 'Ordonnancement émis et transmis au comptable.');
    }

    /**
     * Résout un ordonnancement par id EN APPLIQUANT le périmètre organisationnel (anti-IDOR).
     * Un ordonnancement hors périmètre déclenche un 404.
     */
    private function scopedOrder(string $id): PaymentOrder
    {
        return app(OrganizationScopeService::class)
            ->scopePaymentOrders(PaymentOrder::query())
            ->findOrFail($id);
    }

    public function render()
    {
        $exercise = Exercise::current();

        $orders = collect();
        if ($exercise) {
            $query = PaymentOrder::query()
                ->where('exercise_id', $exercise->id)
                ->with(['liquidation.commitment.thirdParty']);

            // Périmètre organisationnel : ne lister que les ordonnancements accessibles (anti-IDOR).
            app(OrganizationScopeService::class)->scopePaymentOrders($query);

            if ($this->search) {
                $term = "%{$this->search}%";
                $query->where(function ($q) use ($term) {
                    $q->where('reference', 'like', $term)
                        ->orWhere('beneficiary_name', 'like', $term)
                        ->orWhereHas('liquidation', fn ($l) => $l->where('reference', 'like', $term));
                });
            }

            if ($this->statusFilter) {
                $query->where('status', $this->statusFilter);
            }

            if ($this->typeFilter) {
                $query->where('order_type', $this->typeFilter);
            }

            $orders = $query->latest()->paginate(12);
        }

        $validatedLiquidations = collect();
        if ($exercise) {
            // Liquidations ordonnançables du périmètre : validées (ou aval) avec un net > cumul déjà
            // ordonnancé (hors annulés/rejetés/rectifiés/réémis) → autorise les partiels successifs.
            $liqQuery = Liquidation::query()
                ->where('exercise_id', $exercise->id)
                ->whereIn('status', ['validated', 'accounted', 'transmitted', 'partially_ordered'])
                ->whereRaw('net_amount > COALESCE((select sum(ordered_amount) from payment_orders where payment_orders.liquidation_id = liquidations.id and payment_orders.deleted_at is null and payment_orders.status not in (?, ?, ?, ?, ?, ?)), 0)', ['cancelled', 'rejected', 'visa_refused', 'rejected_by_accountant', 'rectified', 'reissued'])
                ->with('commitment.thirdParty')
                ->orderBy('reference');
            app(OrganizationScopeService::class)->scopeLiquidations($liqQuery);
            $validatedLiquidations = $liqQuery->get();
        }

        // Agrégats d'affichage (lecture seule) — voir App\Support\ChainStats.
        $stats = ['total' => 0, 'ok' => 0, 'pending' => 0, 'rejected' => 0, 'amount' => 0.0, 'rate' => 0.0, 'dist' => []];
        $synthesis = [];
        if ($exercise) {
            $statBase = PaymentOrder::query()->where('exercise_id', $exercise->id);
            app(OrganizationScopeService::class)->scopePaymentOrders($statBase);
            $stats = ChainStats::compute($statBase, 'ordered_amount', ['issued', 'transmitted'], ['draft', 'in_control'], ['rejected', 'cancelled']);

            $synthesis = $this->buildSynthesis($exercise->id);
        }

        return view('livewire.ordonnancements.index', [
            'exercise' => $exercise,
            'stats' => $stats,
            'synthesis' => $synthesis,
            'orderTypes' => self::ORDER_TYPES,
            'statusChart' => ChainStats::chart($stats['dist']),
            'orders' => $orders,
            'validatedLiquidations' => $validatedLiquidations,
        ]);
    }

    /**
     * Bandeau de synthèse par étape du circuit (comptages + montants), du périmètre courant. Une seule
     * requête agrégée par statut, projetée sur les grandes étapes de l'ordonnancement.
     *
     * @return array<int, array{key:string,label:string,count:int,amount:float,color:string,icon:string}>
     */
    private function buildSynthesis(string $exerciseId): array
    {
        $base = PaymentOrder::query()->where('exercise_id', $exerciseId);
        app(OrganizationScopeService::class)->scopePaymentOrders($base);

        $rows = $base->selectRaw('status, count(*) as c, coalesce(sum(ordered_amount), 0) as a')
            ->groupBy('status')->get()->keyBy('status');

        $stage = fn (array $statuses) => [
            'count' => (int) collect($statuses)->sum(fn ($s) => (int) ($rows[$s]->c ?? 0)),
            'amount' => (float) collect($statuses)->sum(fn ($s) => (float) ($rows[$s]->a ?? 0)),
        ];

        $stages = [
            ['key' => 'to_issue', 'label' => 'À émettre / signer', 'color' => 'warning', 'icon' => 'clock',
                'statuses' => ['draft', 'in_preparation', 'submitted', 'in_control', 'approved', 'signed', 'ready_to_transmit']],
            ['key' => 'issued', 'label' => 'Émis', 'color' => 'primary', 'icon' => 'check-circle',
                'statuses' => ['issued']],
            ['key' => 'transit', 'label' => 'En transit comptable', 'color' => 'teal', 'icon' => 'paper-airplane',
                'statuses' => ['transmitted', 'received', 'accounting_control']],
            ['key' => 'taken_charge', 'label' => 'Pris en charge', 'color' => 'violet', 'icon' => 'clipboard',
                'statuses' => ['taken_charge']],
            ['key' => 'paid', 'label' => 'Payés', 'color' => 'success', 'icon' => 'wallet',
                'statuses' => ['partially_paid', 'fully_paid', 'paid', 'executed']],
            ['key' => 'rejected', 'label' => 'Rejetés / retournés', 'color' => 'danger', 'icon' => 'x-circle',
                'statuses' => ['returned', 'rejected', 'visa_refused', 'returned_by_accountant', 'rejected_by_accountant', 'cancelled']],
        ];

        return array_map(function ($s) use ($stage) {
            $agg = $stage($s['statuses']);

            return [
                'key' => $s['key'], 'label' => $s['label'], 'color' => $s['color'], 'icon' => $s['icon'],
                'count' => $agg['count'], 'amount' => $agg['amount'],
            ];
        }, $stages);
    }
}
