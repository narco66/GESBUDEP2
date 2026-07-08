<?php

namespace App\Livewire\Engagements;

use App\Enums\EngagementType;
use App\Models\Commitment;
use App\Models\CreditReservation;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\ThirdParty;
use App\Services\Expenditure\CommitmentService;
use App\Services\Security\OrganizationScopeService;
use App\Support\ChainStats;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Engagements — GESBUDEP')]
class Index extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    // Filtres avancés (Lot 7) : type d'engagement (instrument juridique) et nature (initial/partiel/complémentaire).
    public string $typeFilter = '';

    public string $kindFilter = '';

    public bool $showModal = false;

    public ?string $need_id = null;

    public ?string $third_party_id = null;

    // Montant à engager (facultatif) : vide = solde restant ; permet les engagements partiels.
    public ?string $engage_amount = null;

    public function mount(): void
    {
        if ($redirect = \App\Support\Navigation::redirectIfCannotAccessEngagements()) {
            $this->redirect($redirect, navigate: true);

            return;
        }

        $this->authorize('commitments.view');
    }

    /** Un changement de filtre ramène à la première page (évite une page vide hors périmètre du filtre). */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'statusFilter', 'typeFilter', 'kindFilter'], true)) {
            $this->resetPage();
        }
    }

    /** Réinitialise l'ensemble des filtres de la liste. */
    public function resetFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'typeFilter', 'kindFilter']);
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorize('commitments.create');
        $this->clearModalFeedback();
        $this->reset(['need_id', 'third_party_id', 'engage_amount']);
        $this->showModal = true;
    }

    public function save(CommitmentService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('commitments.create');

            $data = $this->validate([
                'need_id' => 'required|uuid|exists:needs,id',
                'third_party_id' => 'required|uuid|exists:third_parties,id',
                'engage_amount' => 'nullable|numeric|min:0',
            ]);

            $need = app(OrganizationScopeService::class)
                ->scopeNeeds(Need::query())
                ->findOrFail($data['need_id']);
            $amount = ($data['engage_amount'] ?? '') === '' ? null : (float) $data['engage_amount'];
            $service->createFromNeed($need, $data['third_party_id'], auth()->id(), $amount);
        }, 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->reset(['need_id', 'third_party_id', 'engage_amount']);
        });
    }

    public function reserve(string $id, CommitmentService $service): void
    {
        $this->authorize('commitments.reserve');
        $service->reserveAll($this->scopedCommitment($id), auth()->id());
        session()->flash('success', 'Crédits réservés sur les lignes budgétaires.');
    }

    public function approve(string $id, CommitmentService $service): void
    {
        $this->authorize('commitments.validate');
        $service->approve($this->scopedCommitment($id), auth()->id());
        session()->flash('success', 'Engagement visé — écritures comptables générées.');
    }

    /**
     * Résout un engagement par id EN APPLIQUANT le périmètre organisationnel (anti-IDOR).
     * Un engagement hors périmètre déclenche un 404.
     */
    private function scopedCommitment(string $id): Commitment
    {
        return app(OrganizationScopeService::class)
            ->scopeCommitments(Commitment::query())
            ->findOrFail($id);
    }

    public function render()
    {
        $exercise = Exercise::current();

        $commitments = collect();
        if ($exercise) {
            $query = Commitment::query()
                ->where('exercise_id', $exercise->id)
                ->with(['thirdParty', 'need', 'lines.creditReservation']);

            // Périmètre organisationnel : ne lister que les engagements des besoins accessibles.
            app(OrganizationScopeService::class)->scopeCommitments($query);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('reference', 'like', "%{$this->search}%")
                        ->orWhereHas('need', fn ($n) => $n->where('reference', 'like', "%{$this->search}%"));
                });
            }

            if ($this->statusFilter) {
                $query->where('status', $this->statusFilter);
            }

            if ($this->typeFilter) {
                $query->where('engagement_type', $this->typeFilter);
            }

            if ($this->kindFilter) {
                $query->where('engagement_kind', $this->kindFilter);
            }

            $commitments = $query->latest()->paginate(12);
        }

        $approvedNeeds = collect();
        if ($exercise) {
            // Besoins approuvés ENCORE engageables : montant validé > cumul net des engagements
            // actifs (permet les engagements partiels ; un besoin totalement engagé est « transformé »).
            $needsQuery = Need::query()
                ->where('exercise_id', $exercise->id)
                ->where('status', 'approved')
                ->whereRaw('needs.estimated_amount > COALESCE((select sum(total_amount - reduced_amount) from commitments where commitments.need_id = needs.id and commitments.deleted_at is null and commitments.status not in (?, ?, ?)), 0)', ['cancelled', 'rejected', 'visa_refused'])
                ->orderBy('reference');
            // Le sélecteur ne propose que les besoins du périmètre de l'utilisateur.
            app(OrganizationScopeService::class)->scopeNeeds($needsQuery);
            $approvedNeeds = $needsQuery->get();
        }

        $suppliers = ThirdParty::query()
            ->whereIn('type', ['supplier', 'contractor'])
            ->where('status', 'active')
            ->orderBy('legal_name')
            ->get();

        // Agrégats d'affichage (lecture seule) — voir App\Support\ChainStats.
        $stats = ['total' => 0, 'ok' => 0, 'pending' => 0, 'rejected' => 0, 'amount' => 0.0, 'rate' => 0.0, 'dist' => []];
        $degage = 0.0;
        $expiringSoon = 0;
        if ($exercise) {
            $statBase = Commitment::query()->where('exercise_id', $exercise->id);
            app(OrganizationScopeService::class)->scopeCommitments($statBase);
            $stats = ChainStats::compute($statBase, 'total_amount', ['approved', 'vised'], ['draft', 'in_control', 'reserved'], ['rejected']);

            // Dégagements cumulés (Lot 5) et réservations à échéance ≤ 30 j sur engagements non visés (Lot 9).
            $degageBase = Commitment::query()->where('exercise_id', $exercise->id);
            app(OrganizationScopeService::class)->scopeCommitments($degageBase);
            $degage = (float) $degageBase->sum('reduced_amount');

            $expiringSoon = CreditReservation::query()
                ->where('status', 'active')
                ->whereNotNull('expires_at')
                ->whereDate('expires_at', '<=', now()->addDays(30))
                ->whereHas('commitmentLine.commitment', function ($q) use ($exercise) {
                    $q->where('exercise_id', $exercise->id)
                        ->whereIn('status', ['draft', 'reserved', 'in_control', 'submitted', 'budget_control', 'returned']);
                    app(OrganizationScopeService::class)->scopeCommitments($q);
                })
                ->count();
        }

        return view('livewire.engagements.index', [
            'exercise' => $exercise,
            'stats' => $stats,
            'statusChart' => ChainStats::chart($stats['dist']),
            'commitments' => $commitments,
            'approvedNeeds' => $approvedNeeds,
            'suppliers' => $suppliers,
            'engagementTypes' => EngagementType::options(),
            'degage' => $degage,
            'expiringSoon' => $expiringSoon,
        ]);
    }
}
