<?php

namespace App\Livewire\Besoins;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\NeedModification;
use App\Services\Expenditure\NeedCorrectionService;
use App\Services\Expenditure\NeedImpactAnalysisService;
use App\Services\Expenditure\NeedRevisionService;
use App\Services\Security\OrganizationScopeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran de RÉVISION (Lot 4, §16.4) d'un besoin validé. Selon l'état et les droits : demande de révision
 * (motif + champs), autorisation/refus (SoD), puis application des modifications déverrouillées créant
 * une nouvelle version. Rappelle la version courante, l'analyse d'impact et l'historique des versions.
 */
#[Layout('layouts.app')]
#[Title('Révision du besoin — GESBUDEP')]
class Revision extends Component
{
    public Need $need;

    public string $reason = '';

    /** @var array<int, string> */
    public array $fields = [];

    public string $authorizationReference = '';

    public string $refuseReason = '';

    // Édition en cours de révision.
    public string $subject = '';

    public string $justification = '';

    public ?string $beneficiary = null;

    public ?string $desired_date = null;

    public string $observations = '';

    public ?string $budget_line_id = null;

    /** @var array<int, array<string, mixed>> */
    public array $lines = [];

    public function mount(Need $need, OrganizationScopeService $scope): void
    {
        $this->authorize('needs.view');
        abort_unless($scope->scopeNeeds(Need::query()->whereKey($need->id))->exists(), 403);

        $this->need = $need->load('lines');
        $this->hydrateEditable();
    }

    private function hydrateEditable(): void
    {
        $this->subject = (string) $this->need->subject;
        $this->justification = (string) $this->need->justification;
        $this->beneficiary = $this->need->beneficiary;
        $this->desired_date = $this->need->desired_date?->toDateString();
        $this->observations = (string) $this->need->observations;
        $this->budget_line_id = $this->need->budget_line_id;
        $this->lines = $this->need->lines->map(fn ($l) => [
            'description' => $l->description, 'quantity' => (string) (float) $l->quantity,
            'unit_price' => (string) (float) $l->unit_price,
        ])->values()->all();
    }

    public function requestRevision(NeedRevisionService $service): void
    {
        $this->authorize('requestRevision', $this->need);
        $this->validate(['reason' => 'required|string|min:5|max:2000']);
        $service->requestRevision($this->need, auth()->id(), ['reason' => $this->reason, 'fields' => $this->fields]);
        $this->reset(['reason', 'fields']);
        session()->flash('success', 'Demande de révision enregistrée (version validée figée).');
    }

    public function authorizeRevision(NeedRevisionService $service): void
    {
        $this->authorize('authorizeRevision', $this->need);
        $service->authorizeRevision($this->pendingRevision(), auth()->id(), ['authorization_reference' => $this->authorizationReference ?: null]);
        $this->need->refresh();
        $this->hydrateEditable();
        session()->flash('success', 'Révision autorisée : le besoin est ouvert en révision.');
    }

    public function refuseRevision(NeedRevisionService $service): void
    {
        $this->authorize('authorizeRevision', $this->need);
        $this->validate(['refuseReason' => 'required|string|min:3|max:2000']);
        $service->refuseRevision($this->pendingRevision(), auth()->id(), $this->refuseReason);
        $this->need->refresh();
        session()->flash('success', 'Demande de révision refusée.');
    }

    public function applyRevision(NeedRevisionService $service): void
    {
        $this->authorize('needs.request-revision');
        $changes = [
            'subject' => $this->subject, 'justification' => $this->justification, 'beneficiary' => $this->beneficiary,
            'desired_date' => $this->desired_date, 'observations' => $this->observations, 'budget_line_id' => $this->budget_line_id,
            'lines' => $this->lines,
        ];
        $service->applyRevision($this->need, auth()->id(), $changes);
        session()->flash('success', 'Révision appliquée : nouvelle version créée et besoin resoumis.');
        $this->redirectRoute('depense.besoins.show', ['need' => $this->need->id], navigate: true);
    }

    private function pendingRevision(): NeedModification
    {
        return NeedModification::query()
            ->where('need_id', $this->need->id)->where('type', 'revision')->where('status', 'requested')
            ->latest('created_at')->firstOrFail();
    }

    public function render(NeedImpactAnalysisService $impact)
    {
        $exercise = Exercise::current();
        $budgetLines = collect();
        if ($exercise && $this->need->status === 'under_revision') {
            $version = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first()?->currentVersion;
            if ($version) {
                $budgetLines = BudgetLine::query()->where('budget_version_id', $version->id)->orderBy('code')->get();
            }
        }

        return view('livewire.besoins.revision', [
            'analysis' => $impact->analyze($this->need),
            'pending' => NeedModification::query()->where('need_id', $this->need->id)->where('type', 'revision')->where('status', 'requested')->latest('created_at')->first(),
            'versions' => $this->need->versions()->with('createdBy')->get(),
            'correctableFields' => NeedCorrectionService::CORRECTABLE_FIELDS,
            'unlocked' => (array) ($this->need->unlocked_fields ?? []),
            'budgetLines' => $budgetLines,
        ]);
    }
}
