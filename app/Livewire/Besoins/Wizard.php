<?php

namespace App\Livewire\Besoins;

use App\Models\Need;
use App\Models\StatusHistory;
use App\Services\Expenditure\NeedCorrectionService;
use App\Services\Expenditure\NeedReopeningService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\NeedValidationResolverService;
use App\Support\Traits\InteractsWithModalFeedback;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Fiche besoin — GESBUDEP')]
class Wizard extends Component
{
    use InteractsWithModalFeedback;

    /** Assistant de consultation en 9 étapes (Lot 6). */
    private const STEP_COUNT = 9;

    public Need $need;

    public int $step = 1;

    public bool $showReasonModal = false;

    public string $reasonAction = '';

    public string $reasonText = '';

    // Retour / demande de complément ciblés (Lot 2).
    /** @var array<int, string> */
    public array $returnFields = [];

    public ?string $correctionDueDate = null;

    public string $correctionPriority = 'medium';

    // Réouverture exceptionnelle (Lot 7).
    public bool $showReopenModal = false;

    public string $reopenReason = '';

    public string $reopenAuthRef = '';

    public function mount(Need $need): void
    {
        $this->authorize('view', $need);

        $this->need = $need->load([
            'lines.budgetLine', 'organizationUnit', 'requester', 'budgetLine', 'exercise',
            'papItem.rbmNode.indicators', 'papItem.rbmNode.parent',
            'assignedN1User', 'assignedN2User', 'validationLogs.user', 'validationLogs.organizationUnit', 'validationLogs.position',
            'validationLogs.commitment', 'commitments',
        ]);
        // Ouverture systématique à la première étape (parcours de lecture naturel) ;
        // la navigation entre étapes est libre et les actions restent gardées par statut.
        $this->step = 1;
    }

    public function goToStep(int $step): void
    {
        // Navigation libre entre les 9 étapes (consultation) ; les actions d'écriture
        // restent protégées par le statut du besoin et par autorisation.
        if ($step >= 1 && $step <= self::STEP_COUNT) {
            $this->step = $step;
        }
    }

    public function submit(NeedService $service): void
    {
        $this->authorize('needs.update');
        $service->submit($this->need);
        $this->need->refresh();
        $this->step = self::STEP_COUNT;
        session()->flash('success', 'Besoin soumis pour validation.');
    }

    public function review(NeedService $service): void
    {
        $this->runValidationAction(function () use ($service) {
            $this->authorize('needs.validate');
            $service->review($this->need, auth()->id());
            $this->need->refresh();
        }, 'Besoin pris en revue (niveau 1).');
    }

    public function approve(NeedService $service): void
    {
        $this->runValidationAction(function () use ($service) {
            $this->authorize('needs.validate');
            $service->approve($this->need, auth()->id());
            $this->need->refresh();
        }, 'Besoin approuvé.');
    }

    /** @param  callable(): void  $action */
    private function runValidationAction(callable $action, string $successMessage): void
    {
        try {
            $action();
            session()->flash('success', $successMessage);
            $this->dispatch('toast', type: 'success', message: $successMessage);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first()
                ?? 'Action impossible. Vérifiez vos droits et le circuit de validation.';
            session()->flash('error', $message);
            $this->dispatch('toast', type: 'danger', message: $message);
            throw $e;
        }
    }

    public function cancel(NeedService $service): void
    {
        $this->authorize('needs.update');
        $service->cancel($this->need, auth()->id());
        $this->need->refresh();
        session()->flash('success', 'Besoin annulé.');
    }

    public function reopen(NeedReopeningService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('reopen', $this->need);
            $this->validate([
                'reopenReason' => 'required|string|min:3|max:2000',
                'reopenAuthRef' => 'required|string|max:255',
            ], [
                'reopenReason.required' => 'Un motif de réouverture est obligatoire.',
                'reopenAuthRef.required' => 'Une référence d\'autorisation est obligatoire.',
            ]);
            $service->reopen($this->need, auth()->id(), ['reason' => $this->reopenReason, 'authorization_reference' => $this->reopenAuthRef]);
            $this->need->refresh();
        }, 'Besoin rouvert (brouillon).', 'showReopenModal', function () {
            $this->reset(['reopenReason', 'reopenAuthRef']);
        });
    }

    public function openReopen(): void
    {
        $this->authorize('reopen', $this->need);
        $this->clearModalFeedback();
        $this->reset(['reopenReason', 'reopenAuthRef']);
        $this->showReopenModal = true;
    }

    public function openReason(string $action): void
    {
        abort_unless(in_array($action, ['return', 'reject', 'complement'], true), 400);
        $this->authorize('needs.validate');
        $this->clearModalFeedback();
        $this->reasonAction = $action;
        $this->reasonText = '';
        $this->returnFields = [];
        $this->correctionDueDate = null;
        $this->correctionPriority = 'medium';
        $this->showReasonModal = true;
    }

    public function confirmReason(NeedService $service, NeedCorrectionService $correction): void
    {
        $message = match ($this->reasonAction) {
            'return' => 'Besoin retourné au demandeur pour correction ciblée.',
            'complement' => 'Complément demandé au demandeur.',
            'reject' => 'Besoin rejeté.',
            default => 'Modification enregistrée avec succès.',
        };

        $this->handleModalAction(function () use ($service, $correction) {
            $this->authorize('needs.validate');
            abort_unless(in_array($this->reasonAction, ['return', 'reject', 'complement'], true), 400);

            $this->validate(
                [
                    'reasonText' => 'required|string|min:3|max:2000',
                    'returnFields' => 'array',
                    'returnFields.*' => 'string|in:'.implode(',', array_keys(NeedCorrectionService::CORRECTABLE_FIELDS)),
                    'correctionDueDate' => 'nullable|date',
                    'correctionPriority' => 'required|in:low,medium,high,critical',
                ],
                ['reasonText.required' => 'Un motif est obligatoire.'],
            );

            $data = [
                'reason' => $this->reasonText,
                'fields' => $this->returnFields,
                'due_date' => $this->correctionDueDate ?: null,
                'priority' => $this->correctionPriority,
            ];

            match ($this->reasonAction) {
                'return' => $correction->returnForCorrection($this->need, auth()->id(), $data),
                'complement' => $correction->requestComplement($this->need, auth()->id(), $data),
                'reject' => $service->reject($this->need, auth()->id(), $this->reasonText),
                default => null,
            };

            $this->need->refresh();
        }, $message, 'showReasonModal', function () {
            $this->reset(['reasonAction', 'reasonText', 'returnFields', 'correctionDueDate', 'correctionPriority']);
        });
    }

    public function render()
    {
        $this->need->loadMissing('lines.budgetLine');

        // Répartition PAP / hors-PAP des lignes du besoin (synthèse financière, étape 5).
        $papAmount = 0.0;
        $horsPapAmount = 0.0;
        foreach ($this->need->lines as $line) {
            $budgetLine = $line->budgetLine ?? $this->need->budgetLine;
            if ($budgetLine?->pap_item_id) {
                $papAmount += (float) $line->estimated_amount;
            } else {
                $horsPapAmount += (float) $line->estimated_amount;
            }
        }

        $history = StatusHistory::query()
            ->where('entity_type', 'Need')
            ->where('entity_id', $this->need->id)
            ->with('changedByUser')
            ->orderByDesc('changed_at')
            ->get();

        $reviewerId = StatusHistory::query()
            ->where('entity_type', 'Need')
            ->where('entity_id', $this->need->id)
            ->where('new_status', 'in_review')
            ->latest('changed_at')
            ->value('changed_by');

        $viewerId = auth()->id();
        $resolver = app(NeedValidationResolverService::class);
        $viewer = auth()->user();
        $n1Candidate = $viewer ? $resolver->findCandidateForUser($this->need, $viewer, 'n1') : null;
        $n2Candidate = $viewer ? $resolver->findCandidateForUser($this->need, $viewer, 'n2') : null;

        $circuit = $resolver->describeCircuit($this->need);
        $spawnedCommitment = $this->need->commitments->first(fn ($c) => $c->status === 'to_process')
            ?? $this->need->commitments->sortByDesc('created_at')->first();

        return view('livewire.besoins.wizard', [
            'steps' => ['Identification', 'PAP & RBM', 'Imputation', 'Lignes', 'Synthèse', 'Justification', 'Pièces', 'Circuit', 'Décision'],
            'papAmount' => $papAmount,
            'horsPapAmount' => $horsPapAmount,
            'history' => $history,
            'correctableFields' => NeedCorrectionService::CORRECTABLE_FIELDS,
            'viewerIsRequester' => $viewerId === $this->need->requester_id,
            'viewerIsReviewer' => $reviewerId && $viewerId === $reviewerId,
            'canTakeReview' => $this->need->status === 'submitted' && $n1Candidate !== null,
            'canFinalApprove' => in_array($this->need->status, ['submitted', 'in_review'], true) && $n2Candidate !== null,
            'canRejectOrReturn' => ($this->need->status === 'submitted' && $n1Candidate !== null)
                || ($this->need->status === 'in_review' && $n2Candidate !== null),
            'assignedN1' => $this->need->assignedN1User,
            'assignedN2' => $this->need->assignedN2User,
            'validationLogs' => $this->need->validationLogs,
            'validationCircuit' => $circuit,
            'spawnedCommitment' => $spawnedCommitment,
        ]);
    }
}
