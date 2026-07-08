<?php

namespace App\Livewire\Besoins;

use App\Models\Exercise;
use App\Models\Need;
use App\Services\Expenditure\NeedService;
use App\Services\Security\OrganizationScopeService;
use App\Support\ChainStats;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Expression de besoins — GESBUDEP')]
class Index extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    /** Filtre de périmètre / vue : my_drafts, mine, my_service, my_direction, pending_action, returned… */
    public string $scopeFilter = '';

    /** Filtre de rattachement PAP : '' (tous) | aligned | off_pap | mixed. */
    public string $papFilter = '';

    // Modale de saisie du motif (retour pour correction / rejet).
    public bool $showReasonModal = false;

    public string $reasonAction = '';

    public ?string $reasonTargetId = null;

    public string $reasonText = '';

    public function mount(): void
    {
        $this->authorize('needs.view');

        if (session()->has('scopeFilter')) {
            $this->scopeFilter = (string) session('scopeFilter');
        } elseif (auth()->user()?->can('needs.validate')) {
            $this->scopeFilter = 'pending_action';
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedScopeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function deleteDraft(string $id, NeedService $service): void
    {
        $need = $this->scopedNeed($id);
        $this->authorize('deleteDraft', $need);
        $service->deleteDraft($need, auth()->id());
        session()->flash('success', 'Suppression effectuée avec succès.');
        $this->dispatch('toast', type: 'success', message: 'Suppression effectuée avec succès.');
    }

    public function submit(string $id, NeedService $service): void
    {
        $need = $this->scopedNeed($id);
        $this->authorize('submit', $need);
        $service->submit($need);
        session()->flash('success', 'Besoin soumis pour validation.');
    }

    public function review(string $id, NeedService $service): void
    {
        $this->authorize('needs.validate');
        $service->review($this->scopedNeed($id), auth()->id());
        session()->flash('success', 'Besoin pris en revue (niveau 1).');
    }

    public function approve(string $id, NeedService $service): void
    {
        $this->authorize('needs.validate');
        $service->approve($this->scopedNeed($id), auth()->id());
        session()->flash('success', 'Besoin approuvé.');
    }

    public function cancel(string $id, NeedService $service): void
    {
        $need = $this->scopedNeed($id);
        $this->authorize($need->requester_id === auth()->id() || $need->created_by === auth()->id() ? 'cancelDirect' : 'cancel', $need);
        $service->cancel($need, auth()->id());
        session()->flash('success', 'Besoin annulé.');
    }

    /** Ouvre la modale de motif pour une action nécessitant une justification (retour / rejet). */
    public function openReason(string $action, string $id): void
    {
        abort_unless(in_array($action, ['return', 'reject'], true), 400);
        $this->authorize('needs.validate');
        $this->clearModalFeedback();
        $this->reasonAction = $action;
        $this->reasonTargetId = $id;
        $this->reasonText = '';
        $this->showReasonModal = true;
    }

    public function confirmReason(NeedService $service): void
    {
        $message = $this->reasonAction === 'return'
            ? 'Besoin retourné au demandeur pour correction.'
            : 'Besoin rejeté.';

        $this->handleModalAction(function () use ($service) {
            $this->authorize('needs.validate');
            abort_unless(in_array($this->reasonAction, ['return', 'reject'], true), 400);

            $this->validate(
                ['reasonText' => 'required|string|min:3|max:2000'],
                ['reasonText.required' => 'Un motif est obligatoire.'],
            );

            $need = $this->scopedNeed((string) $this->reasonTargetId);

            if ($this->reasonAction === 'return') {
                $service->returnForCorrection($need, auth()->id(), $this->reasonText);
            } else {
                $service->reject($need, auth()->id(), $this->reasonText);
            }
        }, $message, 'showReasonModal', function () {
            $this->reset(['reasonAction', 'reasonTargetId', 'reasonText']);
        });
    }

    /**
     * Résout un besoin par id EN APPLIQUANT le périmètre organisationnel de l'utilisateur.
     * Un besoin hors périmètre déclenche un 404 (anti-IDOR horizontal).
     */
    private function scopedNeed(string $id): Need
    {
        return app(OrganizationScopeService::class)
            ->scopeNeeds(Need::query())
            ->findOrFail($id);
    }

    public function render()
    {
        $exercise = Exercise::current();

        $needs = collect();
        if ($exercise) {
            $query = Need::query()
                ->where('exercise_id', $exercise->id)
                ->with(['organizationUnit', 'requester', 'budgetLine'])
                ->withCount('documentLinks as attachments_count');

            app(OrganizationScopeService::class)->scopeNeeds($query);
            $this->applyScopeFilter($query);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('reference', 'like', "%{$this->search}%")
                        ->orWhere('subject', 'like', "%{$this->search}%");
                });
            }

            if ($this->statusFilter) {
                $query->where('status', $this->statusFilter);
            }

            if ($this->papFilter) {
                $query->where('pap_status', $this->papFilter);
            }

            $needs = $query->latest()->paginate(12);
        }

        // Agrégats d'affichage (lecture seule) — voir App\Support\ChainStats.
        $stats = ['total' => 0, 'ok' => 0, 'pending' => 0, 'rejected' => 0, 'amount' => 0.0, 'rate' => 0.0, 'dist' => []];
        $papSplit = collect();
        if ($exercise) {
            $statBase = Need::query()->where('exercise_id', $exercise->id);
            app(OrganizationScopeService::class)->scopeNeeds($statBase);
            $stats = ChainStats::compute($statBase, 'estimated_amount', ['approved', 'transformed'], ['draft', 'submitted', 'in_review'], ['rejected']);

            // Répartition PAP / hors-PAP / mixte (montants estimés) sur le périmètre de l'utilisateur.
            $papBase = Need::query()->where('exercise_id', $exercise->id);
            app(OrganizationScopeService::class)->scopeNeeds($papBase);
            $papSplit = $papBase
                ->selectRaw('pap_status, count(*) as n, coalesce(sum(estimated_amount), 0) as amount')
                ->groupBy('pap_status')
                ->get()
                ->keyBy('pap_status');
        }

        return view('livewire.besoins.index', [
            'exercise' => $exercise,
            'needs' => $needs,
            'stats' => $stats,
            'papSplit' => $papSplit,
            'statusChart' => ChainStats::chart($stats['dist']),
            'showOrgScopeWarning' => $this->hasEmptyOrganizationalScope(),
        ]);
    }

    /** Le validateur n'a aucune affectation active : le périmètre org est vide. */
    private function hasEmptyOrganizationalScope(): bool
    {
        $user = auth()->user();
        if (! $user?->can('needs.validate')) {
            return false;
        }

        $ids = app(OrganizationScopeService::class)->directOrganizationUnitIdsFor($user);

        return $ids !== null && $ids === [];
    }

    /** @param \Illuminate\Database\Eloquent\Builder<Need> $query */
    private function applyScopeFilter($query): void
    {
        $user = auth()->user();
        if (! $user || $this->scopeFilter === '') {
            return;
        }

        $scope = app(OrganizationScopeService::class);

        match ($this->scopeFilter) {
            'my_drafts' => $scope->scopeMyDrafts($query, $user),
            'mine' => $query->where(fn ($q) => $q->where('requester_id', $user->id)->orWhere('created_by', $user->id)),
            'my_service' => $query->when(
                ($ids = $scope->directOrganizationUnitIdsFor($user)) !== null,
                fn ($q) => $ids === [] ? $q->whereRaw('1 = 0') : $q->whereIn('organization_unit_id', $ids)
            ),
            'my_direction' => $query->when(
                ($ids = $scope->directionOrganizationUnitIdsFor($user)) !== null,
                fn ($q) => $ids === [] ? $q->whereRaw('1 = 0') : $q->whereIn('organization_unit_id', $ids)
            ),
            'pending_action' => $query->whereIn('status', ['submitted', 'in_review']),
            'returned' => $query->whereIn('status', ['returned', 'awaiting_completion']),
            'submitted' => $query->where('status', 'submitted'),
            'approved' => $query->whereIn('status', ['approved', 'reserved', 'transformed']),
            'rejected' => $query->where('status', 'rejected'),
            'cancelled' => $query->where('status', 'cancelled'),
            default => null,
        };
    }
}
