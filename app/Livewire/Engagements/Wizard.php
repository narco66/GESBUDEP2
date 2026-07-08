<?php

namespace App\Livewire\Engagements;

use App\Enums\EngagementType;
use App\Models\Commitment;
use App\Models\Exercise;
use App\Models\User;
use App\Services\Budget\BudgetLedgerService;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\ContractService;
use App\Services\Security\OrganizationScopeService;
use App\Support\Traits\InteractsWithModalFeedback;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Fiche engagement — GESBUDEP')]
class Wizard extends Component
{
    use InteractsWithModalFeedback;

    public Commitment $commitment;

    public int $step = 1;

    public ?string $contract_id = null;

    public string $new_contract_title = '';

    public string $new_contract_reference = '';

    // Engagement administratif (décision interne autorisant la dépense).
    public ?string $acquisition_mode = null;

    // Type d'engagement (instrument juridique) — détermine les pièces justificatives obligatoires.
    public ?string $engagement_type = null;

    public ?string $authority_id = null;

    public string $admin_note = '';

    // Décomposition financière (HT / TVA / TTC / net).
    public float $tva_rate = 0;

    public float $deductions_amount = 0;

    public float $advances_amount = 0;

    public float $discounts_amount = 0;

    public float $penalties_amount = 0;

    // Modale de saisie du motif (retour / rejet / refus de visa).
    public bool $showReasonModal = false;

    public string $reasonAction = '';

    public string $reasonText = '';

    // Modale de réduction / dégagement (Lot 5).
    public bool $showReduceModal = false;

    public ?string $reduceAmount = null;

    public string $reduceReason = '';

    public function mount(Commitment $commitment): void
    {
        if ($redirect = \App\Support\Navigation::redirectIfCannotAccessEngagements()) {
            $this->redirect($redirect, navigate: true);

            return;
        }

        $this->authorize('commitments.view');

        // Périmètre organisationnel : un engagement hors périmètre est inaccessible (anti-IDOR).
        $inScope = app(OrganizationScopeService::class)
            ->scopeCommitments(Commitment::query())
            ->whereKey($commitment->getKey())
            ->exists();
        abort_unless($inScope, 404);

        $this->commitment = $commitment->load(['thirdParty', 'need', 'contract', 'lines.creditReservation', 'exercise']);
        $this->step = max(1, min(5, (int) $commitment->current_step ?: 1));
        $this->contract_id = $commitment->contract_id;
        $this->acquisition_mode = $commitment->acquisition_mode;
        $this->engagement_type = $commitment->engagement_type;
        $this->authority_id = $commitment->authority_id;
        $this->admin_note = (string) $commitment->description;
        $ht = (float) $commitment->amount_ht;
        $this->tva_rate = $ht > 0 ? round((float) $commitment->taxes_amount / $ht * 100, 2) : 0.0;
        $this->deductions_amount = (float) $commitment->deductions_amount;
        $this->advances_amount = (float) $commitment->advances_amount;
        $this->discounts_amount = (float) $commitment->discounts_amount;
        $this->penalties_amount = (float) $commitment->penalties_amount;
    }

    public function saveFinancials(CommitmentService $service): void
    {
        $this->authorize('commitments.create');

        $data = $this->validate([
            'tva_rate' => 'numeric|min:0|max:100',
            'deductions_amount' => 'numeric|min:0',
            'advances_amount' => 'numeric|min:0',
            'discounts_amount' => 'numeric|min:0',
            'penalties_amount' => 'numeric|min:0',
        ]);

        $service->updateFinancials($this->commitment, $data, auth()->id());
        $this->refreshCommitment();
        session()->flash('success', 'Décomposition financière mise à jour.');
    }

    public function saveAdministrative(CommitmentService $service): void
    {
        $this->authorize('commitments.create');

        $data = $this->validate([
            'acquisition_mode' => 'required|string|max:60',
            'engagement_type' => ['nullable', Rule::enum(EngagementType::class)],
            'authority_id' => 'nullable|uuid|exists:users,id',
            'admin_note' => 'nullable|string|max:2000',
        ]);

        $service->recordAdministrative($this->commitment, [
            'acquisition_mode' => $data['acquisition_mode'],
            'engagement_type' => $data['engagement_type'] ?: null,
            'authority_id' => $data['authority_id'] ?: null,
            'description' => $data['admin_note'] ?: null,
        ], auth()->id());

        $this->refreshCommitment();
        session()->flash('success', 'Engagement administratif enregistré.');
    }

    public function budgetControl(CommitmentService $service): void
    {
        $this->authorize('commitments.validate');
        $service->budgetControl($this->commitment, auth()->id());
        $this->refreshCommitment();
        session()->flash('success', 'Contrôle budgétaire validé.');
    }

    public function goToStep(int $step): void
    {
        if ($step <= max($this->commitment->current_step, 1)) {
            $this->step = $step;
        }
    }

    public function reserve(CommitmentService $service): void
    {
        $this->authorize('commitments.reserve');
        $service->reserveAll($this->commitment, auth()->id());
        $this->refreshCommitment();
        $this->step = 2;
        session()->flash('success', 'Crédits réservés.');
    }

    public function saveLegal(CommitmentService $commitmentService, ContractService $contractService): void
    {
        $this->authorize('commitments.legal');

        if ($this->contract_id) {
            $commitmentService->recordLegal($this->commitment, $this->contract_id, auth()->id());
        } else {
            $data = $this->validate([
                'new_contract_title' => 'required|string|max:255',
                'new_contract_reference' => 'required|string|max:60',
            ]);
            $exercise = Exercise::current();
            $contract = $contractService->create([
                'exercise_id' => $exercise->id,
                'third_party_id' => $this->commitment->third_party_id,
                'reference' => $data['new_contract_reference'],
                'title' => $data['new_contract_title'],
                'amount' => $this->commitment->total_amount,
                'currency_id' => $this->commitment->currency_id,
                'signed_at' => now()->toDateString(),
            ], auth()->id());
            $commitmentService->recordLegal($this->commitment, $contract->id, auth()->id());
        }

        $this->refreshCommitment();
        $this->step = 3;
        session()->flash('success', 'Engagement juridique enregistré.');
    }

    public function saveAccounting(CommitmentService $service): void
    {
        $this->authorize('commitments.account');
        $service->recordAccounting($this->commitment, auth()->id());
        $this->refreshCommitment();
        $this->step = 4;
        session()->flash('success', 'Engagement comptable validé.');
    }

    public function submit(CommitmentService $service): void
    {
        $this->authorize('commitments.create');
        $service->submit($this->commitment, auth()->id());
        $this->refreshCommitment();
        session()->flash('success', 'Engagement soumis pour visa.');
    }

    public function approve(CommitmentService $service): void
    {
        $this->authorize('commitments.validate');
        $service->approve($this->commitment, auth()->id());
        $this->refreshCommitment();
        $this->step = 5;
        session()->flash('success', 'Engagement visé.');
    }

    public function openReason(string $action): void
    {
        abort_unless(in_array($action, ['return', 'reject', 'refuse'], true), 400);
        $this->authorize('commitments.validate');
        $this->clearModalFeedback();
        $this->reasonAction = $action;
        $this->reasonText = '';
        $this->showReasonModal = true;
    }

    public function confirmReason(CommitmentService $service): void
    {
        $message = [
            'return' => 'Engagement retourné au gestionnaire pour correction.',
            'reject' => 'Engagement rejeté.',
            'refuse' => 'Visa refusé — crédits libérés.',
        ][$this->reasonAction] ?? 'Modification enregistrée avec succès.';
        $terminal = in_array($this->reasonAction, ['reject', 'refuse'], true);

        $this->handleModalAction(function () use ($service) {
            $this->authorize('commitments.validate');
            abort_unless(in_array($this->reasonAction, ['return', 'reject', 'refuse'], true), 400);

            $this->validate(
                ['reasonText' => 'required|string|min:3|max:2000'],
                ['reasonText.required' => 'Un motif est obligatoire.'],
            );

            match ($this->reasonAction) {
                'return' => $service->returnForCorrection($this->commitment, auth()->id(), $this->reasonText),
                'reject' => $service->reject($this->commitment, auth()->id(), $this->reasonText),
                'refuse' => $service->refuseVisa($this->commitment, auth()->id(), $this->reasonText),
                default => null,
            };
        }, $message, 'showReasonModal', function () use ($terminal) {
            $this->reset(['reasonAction', 'reasonText']);

            if ($terminal) {
                $this->redirect(route('depense.engagements'), navigate: true);

                return;
            }
            $this->refreshCommitment();
        });
    }

    public function cancel(CommitmentService $service): void
    {
        $this->authorize('commitments.validate');
        $service->cancel($this->commitment, auth()->id());
        session()->flash('success', 'Engagement annulé — le crédit réservé a été libéré.');
        $this->redirect(route('depense.engagements'), navigate: true);
    }

    /** Ouvre la modale de réduction / dégagement d'un engagement visé (Lot 5). */
    public function openReduce(): void
    {
        $this->authorize('commitments.validate');
        $this->clearModalFeedback();
        $this->reduceAmount = null;
        $this->reduceReason = '';
        $this->showReduceModal = true;
    }

    public function confirmReduce(CommitmentService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('commitments.validate');
            $data = $this->validate([
                'reduceAmount' => 'required|numeric|min:0',
                'reduceReason' => 'required|string|min:3|max:2000',
            ], ['reduceReason.required' => 'Un motif de réduction est obligatoire.']);

            $service->reduce($this->commitment, (float) $data['reduceAmount'], auth()->id(), $data['reduceReason']);
            $this->refreshCommitment();
        }, 'Engagement réduit — le solde dégagé est revenu au crédit disponible.', 'showReduceModal', function () {
            $this->reset(['reduceAmount', 'reduceReason']);
        });
    }

    /** Crée un engagement complémentaire pour le solde du besoin restant à engager (Lot 5). */
    public function createComplement(CommitmentService $service): void
    {
        $this->authorize('commitments.create');
        $complement = $service->createComplement($this->commitment, auth()->id());
        session()->flash('success', 'Engagement complémentaire créé sur le solde du besoin.');
        $this->redirect(route('depense.engagements.show', $complement), navigate: true);
    }

    private function refreshCommitment(): void
    {
        $this->commitment->refresh();
        $this->commitment->load(['thirdParty', 'need', 'contract', 'lines.creditReservation', 'exercise', 'authority', 'budgetControlledBy']);
        $this->contract_id = $this->commitment->contract_id;
        $this->acquisition_mode = $this->commitment->acquisition_mode;
        $this->engagement_type = $this->commitment->engagement_type;
        $this->authority_id = $this->commitment->authority_id;
        $this->admin_note = (string) $this->commitment->description;
    }

    public function render(ContractService $contractService, BudgetLedgerService $ledger, CommitmentService $commitmentService)
    {
        // Contrôle budgétaire (lecture seule) : soldes de la ligne d'imputation du besoin.
        $line = $this->commitment->need?->budgetLine;
        $line?->loadMissing('allocation');
        $bal = $line ? $ledger->lineBalances($line) : ['revised' => 0, 'reserved' => 0, 'engaged' => 0, 'available' => 0, 'engagement_rate' => 0];
        $engaged = (float) $this->commitment->total_amount;
        $available = (float) $bal['available'];
        $dispoAvant = $available + (float) $bal['reserved'];
        $budgetSummary = [
            'initial' => (float) ($line?->allocation?->original_amount ?? 0),
            'revised' => (float) $bal['revised'],
            'reserved' => (float) $bal['reserved'],
            'engaged_line' => (float) $bal['engaged'],
            'engaged' => $engaged,
            'available' => $available,
            'dispo_avant' => $dispoAvant,
            'dispo_apres' => $available, // après visa : réservation → engagement (neutre sur le disponible)
            'demande' => (float) ($this->commitment->need?->estimated_amount ?? 0),
            'rate' => (float) $bal['engagement_rate'],
            'overrun' => $engaged > $dispoAvant + 0.0001,
        ];

        // Engagements partiels/complémentaires du même besoin (chaînage) + solde restant à engager.
        $need = $this->commitment->need;
        $relatedCommitments = collect();
        $remainingToCommit = 0.0;
        if ($need) {
            $relatedCommitments = Commitment::query()
                ->where('need_id', $need->id)
                ->whereKeyNot($this->commitment->getKey())
                ->orderBy('created_at')
                ->get(['id', 'reference', 'engagement_kind', 'total_amount', 'reduced_amount', 'status']);
            $remainingToCommit = $commitmentService->remainingToCommit($need);
        }

        // Pièces justificatives conditionnelles (Lot 6) : requises par type d'engagement + manquantes.
        $requiredDocs = $commitmentService->requiredDocumentTypes($this->commitment);
        $missingDocs = $commitmentService->missingRequiredDocuments($this->commitment);

        return view('livewire.engagements.wizard', [
            'steps' => ['Informations', 'Réservation', 'Juridique', 'Comptable', 'Validation'],
            'contracts' => $contractService->forThirdParty($this->commitment->third_party_id, $this->commitment->exercise),
            'budgetSummary' => $budgetSummary,
            'relatedCommitments' => $relatedCommitments,
            'remainingToCommit' => $remainingToCommit,
            'requiredDocs' => $requiredDocs,
            'missingDocs' => $missingDocs,
            'engagementTypes' => EngagementType::options(),
            'authorities' => User::query()->where('status', 'active')
                ->whereHas('roles', fn ($q) => $q->whereIn('name', ['ordonnateur', 'decideur', 'administrateur', 'administrateur_fonctionnel']))
                ->orderBy('display_name')->get(),
        ]);
    }
}
