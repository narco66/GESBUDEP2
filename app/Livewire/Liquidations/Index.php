<?php

namespace App\Livewire\Liquidations;

use App\Models\Commitment;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\ServiceCertification;
use App\Services\Expenditure\LiquidationService;
use App\Services\Security\OrganizationScopeService;
use App\Support\ChainStats;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Liquidations — GESBUDEP')]
class Index extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    // Filtre avancé (Lot 7) : type de liquidation (unique/partielle/définitive/rectificative…).
    public string $typeFilter = '';

    public bool $showModal = false;

    public ?string $commitment_id = null;

    public string $invoice_reference = '';

    public string $invoice_date = '';

    public string $gross_amount = '';

    public string $taxes_amount = '0';

    public string $deductions_amount = '0';

    public function mount(): void
    {
        $this->authorize('liquidations.view');
        $this->invoice_date = now()->toDateString();
    }

    /** Un changement de filtre ramène à la première page. */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'statusFilter', 'typeFilter'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'typeFilter']);
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorize('liquidations.create');
        $this->clearModalFeedback();
        $this->reset(['commitment_id', 'invoice_reference', 'gross_amount', 'taxes_amount', 'deductions_amount']);
        $this->invoice_date = now()->toDateString();
        $this->showModal = true;
    }

    public function save(LiquidationService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('liquidations.create');

            $data = $this->validate([
                'commitment_id' => 'required|uuid|exists:commitments,id',
                'invoice_reference' => 'nullable|string|max:60',
                'invoice_date' => 'required|date',
                'gross_amount' => 'required|numeric|min:1',
                'taxes_amount' => 'nullable|numeric|min:0',
                'deductions_amount' => 'nullable|numeric|min:0',
            ]);

            $commitment = app(OrganizationScopeService::class)
                ->scopeCommitments(Commitment::query()->with('exercise'))
                ->findOrFail($data['commitment_id']);
            $service->createFromCommitment($commitment, $data);
        }, 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->reset(['commitment_id', 'invoice_reference', 'gross_amount', 'taxes_amount', 'deductions_amount']);
        });
    }

    public function validateLiquidation(string $id, LiquidationService $service): void
    {
        $this->authorize('liquidations.validate');
        $service->validate($this->scopedLiquidation($id));
        session()->flash('success', 'Liquidation validée.');
    }

    /**
     * Résout une liquidation par id EN APPLIQUANT le périmètre organisationnel (anti-IDOR).
     * Une liquidation hors périmètre déclenche un 404.
     */
    private function scopedLiquidation(string $id): Liquidation
    {
        return app(OrganizationScopeService::class)
            ->scopeLiquidations(Liquidation::query())
            ->findOrFail($id);
    }

    public function render()
    {
        $exercise = Exercise::current();

        $liquidations = collect();
        if ($exercise) {
            $query = Liquidation::query()
                ->where('exercise_id', $exercise->id)
                ->with(['commitment.thirdParty', 'commitment.need']);

            // Périmètre organisationnel : ne lister que les liquidations accessibles (anti-IDOR).
            app(OrganizationScopeService::class)->scopeLiquidations($query);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('reference', 'like', "%{$this->search}%")
                        ->orWhere('invoice_reference', 'like', "%{$this->search}%");
                });
            }

            if ($this->statusFilter) {
                $query->where('status', $this->statusFilter);
            }

            if ($this->typeFilter) {
                $query->where('liquidation_type', $this->typeFilter);
            }

            $liquidations = $query->latest()->paginate(12);
        }

        $eligibleCommitments = collect();
        if ($exercise) {
            // Engagements liquidables du périmètre : visés/approuvés OU réduits (net engagé > 0),
            // non encore totalement liquidés (le contrôle fin du reste à liquider est au service).
            // Engagements liquidables : net engagé (total − dégagements) > cumul déjà liquidé
            // (hors rejetées/annulées/rectifiées) → autorise les liquidations partielles successives.
            $eligibleQuery = Commitment::query()
                ->where('exercise_id', $exercise->id)
                ->whereIn('status', ['approved', 'vised', 'reduced'])
                ->whereRaw('(total_amount - reduced_amount) > COALESCE((select sum(net_amount) from liquidations where liquidations.commitment_id = commitments.id and liquidations.deleted_at is null and liquidations.status not in (?, ?, ?)), 0)', ['rejected', 'cancelled', 'rectified'])
                ->with('thirdParty')
                ->orderBy('reference');
            app(OrganizationScopeService::class)->scopeCommitments($eligibleQuery);
            $eligibleCommitments = $eligibleQuery->get();
        }

        // Agrégats d'affichage (lecture seule) — voir App\Support\ChainStats.
        $stats = ['total' => 0, 'ok' => 0, 'pending' => 0, 'rejected' => 0, 'amount' => 0.0, 'rate' => 0.0, 'dist' => []];
        $retenues = 0.0;
        $netTotal = 0.0;
        $toLiquidate = 0;
        if ($exercise) {
            $statBase = Liquidation::query()->where('exercise_id', $exercise->id);
            app(OrganizationScopeService::class)->scopeLiquidations($statBase);
            $stats = ChainStats::compute($statBase, 'net_amount', ['validated'], ['service_done', 'in_control'], ['rejected']);

            // KPI (Lot 9) : cumul des retenues, du net à payer, et services faits certifiés non liquidés.
            $agg = Liquidation::query()->where('exercise_id', $exercise->id)->whereNotIn('status', ['rejected', 'cancelled', 'rectified']);
            app(OrganizationScopeService::class)->scopeLiquidations($agg);
            $rows = $agg->get(['taxes_amount', 'deductions_amount', 'penalties_amount', 'net_amount']);
            $retenues = (float) $rows->sum(fn ($r) => (float) $r->taxes_amount + (float) $r->deductions_amount + (float) $r->penalties_amount);
            $netTotal = (float) $rows->sum('net_amount');

            $toLiquidate = ServiceCertification::query()
                ->where('status', 'certified')
                ->whereHas('commitment', function ($q) use ($exercise) {
                    $q->where('exercise_id', $exercise->id);
                    app(OrganizationScopeService::class)->scopeCommitments($q);
                })
                ->whereDoesntHave('commitment.liquidations', fn ($q) => $q->whereNotIn('status', ['rejected', 'cancelled', 'rectified']))
                ->count();
        }

        return view('livewire.liquidations.index', [
            'exercise' => $exercise,
            'stats' => $stats,
            'statusChart' => ChainStats::chart($stats['dist']),
            'liquidations' => $liquidations,
            'eligibleCommitments' => $eligibleCommitments,
            'retenues' => $retenues,
            'netTotal' => $netTotal,
            'toLiquidate' => $toLiquidate,
        ]);
    }
}
