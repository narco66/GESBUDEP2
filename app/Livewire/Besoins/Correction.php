<?php

namespace App\Livewire\Besoins;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\NeedModification;
use App\Services\Expenditure\NeedCorrectionService;
use App\Services\Security\OrganizationScopeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran de CORRECTION CIBLÉE (Lot 2, §16.3). Un besoin retourné / en attente de complément n'ouvre à
 * l'édition QUE les champs déverrouillés par le valideur ; les autres sont affichés en lecture seule.
 * Le motif du retour, le délai et la priorité sont rappelés. La resoumission relance le circuit.
 */
#[Layout('layouts.app')]
#[Title('Correction du besoin — GESBUDEP')]
class Correction extends Component
{
    public Need $need;

    public string $subject = '';

    public string $justification = '';

    public ?string $beneficiary = null;

    public ?string $desired_date = null;

    public string $observations = '';

    public ?string $budget_line_id = null;

    /** @var array<int, array<string, mixed>> */
    public array $lines = [];

    /** @var array<int, string> */
    public array $unlocked = [];

    public function mount(Need $need, OrganizationScopeService $scope): void
    {
        // Anti-IDOR + permission + statut (via NeedPolicy::correct).
        $this->authorize('correct', $need);
        abort_unless($scope->scopeNeeds(Need::query()->whereKey($need->id))->exists(), 403);

        $this->need = $need->load('lines');
        $this->unlocked = (array) ($need->unlocked_fields ?? []);

        $this->subject = (string) $need->subject;
        $this->justification = (string) $need->justification;
        $this->beneficiary = $need->beneficiary;
        $this->desired_date = $need->desired_date?->toDateString();
        $this->observations = (string) $need->observations;
        $this->budget_line_id = $need->budget_line_id;
        $this->lines = $need->lines->map(fn ($l) => [
            'description' => $l->description, 'item_type' => $l->item_type,
            'quantity' => (string) (float) $l->quantity, 'unit_price' => (string) (float) $l->unit_price,
            'budget_line_id' => (string) $l->budget_line_id, 'unit_of_measure' => (string) $l->unit_of_measure,
            'specifications' => (string) $l->specifications,
        ])->values()->all();
    }

    private function isUnlocked(string $field): bool
    {
        return $this->unlocked === [] || in_array($field, $this->unlocked, true);
    }

    public function save(NeedCorrectionService $service): void
    {
        $this->authorize('correct', $this->need);

        $changes = [];
        foreach (['subject', 'justification', 'beneficiary', 'desired_date', 'observations', 'budget_line_id'] as $field) {
            if ($this->isUnlocked($field)) {
                $changes[$field] = $this->{$field};
            }
        }
        if ($this->isUnlocked('lines')) {
            $changes['lines'] = $this->lines;
        }

        $service->applyCorrection($this->need, auth()->id(), $changes);
        $this->need->refresh();
        session()->flash('success', 'Correction enregistrée.');
    }

    public function resubmit(NeedCorrectionService $service): void
    {
        $this->authorize('correct', $this->need);
        $this->save($service);
        $service->resubmit($this->need, auth()->id());
        session()->flash('success', 'Besoin corrigé et resoumis.');
        $this->redirectRoute('depense.besoins.show', ['need' => $this->need->id], navigate: true);
    }

    public function render()
    {
        $exercise = Exercise::current();
        $budgetLines = collect();
        if ($exercise && $this->isUnlocked('budget_line_id')) {
            $version = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first()?->currentVersion;
            if ($version) {
                $budgetLines = BudgetLine::query()->where('budget_version_id', $version->id)->orderBy('code')->get();
            }
        }

        return view('livewire.besoins.correction', [
            'return' => NeedModification::query()
                ->where('need_id', $this->need->id)
                ->where('type', 'return_scope')
                ->latest('created_at')->first(),
            'correctableFields' => NeedCorrectionService::CORRECTABLE_FIELDS,
            'budgetLines' => $budgetLines,
        ]);
    }
}
