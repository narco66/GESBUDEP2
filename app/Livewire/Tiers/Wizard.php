<?php

namespace App\Livewire\Tiers;

use App\Models\ThirdParty;
use App\Services\ThirdParty\ThirdPartyBankAccountService;
use App\Services\ThirdParty\ThirdPartyDuplicateDetectionService;
use App\Services\ThirdParty\ThirdPartyQualificationService;
use App\Services\ThirdParty\ThirdPartyRiskService;
use App\Services\ThirdParty\ThirdPartyService;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Fiche détaillée d'un tiers (Lot 8) : onglets (résumé, contacts, banque, fiscalité, documents,
 * qualification, risques, opérations, historique) et actions de cycle de vie (soumettre, qualifier,
 * valider, suspendre, bloquer, restaurer) + ajout de contacts, comptes bancaires et évaluations de risque.
 */
#[Layout('layouts.app')]
#[Title('Fiche tiers — GESBUDEP')]
class Wizard extends Component
{
    use InteractsWithModalFeedback;

    public ThirdParty $tp;

    public string $tab = 'summary';

    // Modale de motif (suspension / blocage / rejet / restauration).
    public bool $showReasonModal = false;

    public string $reasonAction = '';

    public string $reasonText = '';

    // Ajout de contact.
    public string $contact_name = '';

    public string $contact_function = '';

    public string $contact_email = '';

    // Ajout de compte bancaire.
    public string $bank_name = '';

    public string $iban_or_account = '';

    // Évaluation de risque.
    public string $risk_level = 'medium';

    public string $risk_reason = '';

    public function mount(ThirdParty $tp): void
    {
        $this->authorize('tiers.view');
        $this->tp = $tp;
    }

    public function submitTier(ThirdPartyQualificationService $service): void
    {
        $this->authorize('tiers.qualify');
        $service->submit($this->tp, auth()->id());
        $this->refresh('Tiers soumis à la qualification.');
    }

    public function qualify(ThirdPartyQualificationService $service): void
    {
        $this->authorize('tiers.qualify');
        $service->qualify($this->tp, auth()->id());
        $this->refresh('Tiers qualifié.');
    }

    public function validateTier(ThirdPartyQualificationService $service): void
    {
        $this->authorize('tiers.validate');
        $service->validate($this->tp, auth()->id());
        $this->refresh('Tiers validé.');
    }

    public function openReason(string $action): void
    {
        abort_unless(in_array($action, ['suspend', 'block', 'reject', 'restore'], true), 400);
        $this->clearModalFeedback();
        $this->reasonAction = $action;
        $this->reasonText = '';
        $this->showReasonModal = true;
    }

    public function confirmReason(ThirdPartyService $tpService, ThirdPartyRiskService $riskService, ThirdPartyQualificationService $qualService): void
    {
        $this->handleModalAction(function () use ($tpService, $riskService, $qualService) {
            abort_unless(in_array($this->reasonAction, ['suspend', 'block', 'reject', 'restore'], true), 400);
            $this->validate(['reasonText' => 'required|string|min:3|max:2000'], ['reasonText.required' => 'Un motif est obligatoire.']);

            match ($this->reasonAction) {
                'suspend' => $this->act('tiers.suspend', fn () => $tpService->suspend($this->tp, auth()->id(), $this->reasonText)),
                'block' => $this->act('tiers.block', fn () => $riskService->block($this->tp, ['reason' => $this->reasonText, 'block_type' => 'temporary'], auth()->id())),
                'reject' => $this->act('tiers.qualify', fn () => $qualService->reject($this->tp, auth()->id(), $this->reasonText)),
                'restore' => $this->act('tiers.restore', fn () => $tpService->restore($this->tp, auth()->id(), $this->reasonText)),
                default => null,
            };
        }, 'Décision enregistrée avec succès.', 'showReasonModal', function () {
            $this->reset(['reasonAction', 'reasonText']);
            $this->tp->refresh();
        });
    }

    private function act(string $permission, \Closure $callback): void
    {
        $this->authorize($permission);
        $callback();
    }

    public function addContact(): void
    {
        $this->authorize('tiers.update');
        $this->validate(['contact_name' => 'required|string|max:255', 'contact_email' => 'nullable|email']);
        $this->tp->contacts()->create([
            'name' => $this->contact_name, 'function' => $this->contact_function, 'email' => $this->contact_email,
            'is_primary' => $this->tp->contacts()->count() === 0,
        ]);
        $this->reset(['contact_name', 'contact_function', 'contact_email']);
        $this->refresh('Contact ajouté.');
    }

    public function addBankAccount(ThirdPartyBankAccountService $service): void
    {
        $this->authorize('tiers.bank-account.create');
        $this->validate(['bank_name' => 'required|string|max:255', 'iban_or_account' => 'required|string|max:60']);
        $service->add($this->tp, ['bank_name' => $this->bank_name, 'iban_or_account' => $this->iban_or_account], auth()->id());
        $this->reset(['bank_name', 'iban_or_account']);
        $this->refresh('Compte bancaire ajouté (en attente de validation).');
    }

    public function validateBankAccount(string $accountId, ThirdPartyBankAccountService $service): void
    {
        $this->authorize('tiers.bank-account.validate');
        $account = $this->tp->bankAccounts()->findOrFail($accountId);
        $service->validate($account, auth()->id());
        $this->refresh('Compte bancaire validé.');
    }

    public function assessRisk(ThirdPartyRiskService $service): void
    {
        $this->authorize('tiers.risk.manage');
        $this->validate(['risk_level' => 'required|in:low,medium,high,critical', 'risk_reason' => 'required|string|min:3']);
        $service->assess($this->tp, ['level' => $this->risk_level, 'reason' => $this->risk_reason], auth()->id());
        $this->reset(['risk_reason']);
        $this->refresh('Évaluation de risque enregistrée.');
    }

    private function refresh(string $message): void
    {
        $this->tp->refresh();
        session()->flash('success', $message);
    }

    public function render(ThirdPartyDuplicateDetectionService $dup, ThirdPartyQualificationService $qual)
    {
        $this->tp->load(['categories', 'contacts', 'addresses', 'bankAccounts', 'taxProfile', 'documents', 'risks', 'blocks']);

        return view('livewire.tiers.wizard', [
            'checks' => $qual->checks($this->tp),
            'duplicates' => $dup->findDuplicates($this->tp),
            'currentRisk' => app(ThirdPartyRiskService::class)->currentRisk($this->tp),
        ]);
    }
}
