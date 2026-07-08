<?php

namespace App\Livewire\Liquidations;

use App\Models\GoodsReceipt;
use App\Models\Liquidation;
use App\Models\ServiceCertification;
use App\Services\Expenditure\LiquidationCalculationService;
use App\Services\Expenditure\LiquidationReconciliationService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\ServiceCertificationService;
use App\Services\Expenditure\TaxWithholdingService;
use App\Services\Security\OrganizationScopeService;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Fiche liquidation — GESBUDEP')]
class Wizard extends Component
{
    use InteractsWithModalFeedback;

    public Liquidation $liquidation;

    // Modale de saisie du motif (retour / rejet / refus de visa / suspension).
    public bool $showReasonModal = false;

    public string $reasonAction = '';

    public string $reasonText = '';

    // Modale de constatation du service fait.
    public bool $showServiceModal = false;

    public string $service_nature = '';

    public ?string $service_period_start = null;

    public ?string $service_period_end = null;

    public bool $service_blocking_reserve = false;

    public string $service_reserves = '';

    // Modale de calcul financier (Lot 5) — surcharges des taux/montants du référentiel.
    public bool $showCalcModal = false;

    public ?string $tva_rate = null;

    public ?string $rg_rate = null;

    public ?string $rf_rate = null;

    public ?string $rs_rate = null;

    public string $penalties_amount = '0';

    public ?string $penalty_cap = null;

    public string $advance_recovery = '0';

    public string $credit_notes_amount = '0';

    public string $discounts_amount = '0';

    // Modale de rectification (Lot 6).
    public bool $showRectifyModal = false;

    public string $rectify_reason = '';

    public ?string $rectify_gross = null;

    public function mount(Liquidation $liquidation): void
    {
        $this->authorize('liquidations.view');

        // Périmètre organisationnel : une liquidation hors périmètre est inaccessible (anti-IDOR).
        $inScope = app(OrganizationScopeService::class)
            ->scopeLiquidations(Liquidation::query())
            ->whereKey($liquidation->getKey())
            ->exists();
        abort_unless($inScope, 404);

        $this->liquidation = $liquidation->load(['commitment.thirdParty', 'commitment.need', 'exercise']);
    }

    public function submit(LiquidationService $service): void
    {
        $this->authorize('liquidations.create');
        $service->submit($this->liquidation);
        $this->refreshLiquidation();
        session()->flash('success', 'Liquidation soumise au contrôle.');
    }

    public function validateLiquidation(LiquidationService $service): void
    {
        $this->authorize('liquidations.validate');
        $service->validate($this->liquidation);
        $this->refreshLiquidation();
        session()->flash('success', 'Liquidation validée.');
    }

    public function openReason(string $action): void
    {
        abort_unless(in_array($action, ['return', 'reject', 'refuse', 'suspend'], true), 400);
        $this->authorize('liquidations.validate');
        $this->clearModalFeedback();
        $this->reasonAction = $action;
        $this->reasonText = '';
        $this->showReasonModal = true;
    }

    public function confirmReason(LiquidationService $service): void
    {
        $message = [
            'return' => 'Liquidation retournée au gestionnaire pour correction.',
            'reject' => 'Liquidation rejetée.',
            'refuse' => 'Visa refusé.',
            'suspend' => 'Liquidation suspendue.',
        ][$this->reasonAction] ?? 'Modification enregistrée avec succès.';
        $terminal = in_array($this->reasonAction, ['reject', 'refuse'], true);

        $this->handleModalAction(function () use ($service) {
            $this->authorize('liquidations.validate');
            abort_unless(in_array($this->reasonAction, ['return', 'reject', 'refuse', 'suspend'], true), 400);

            $this->validate(
                ['reasonText' => 'required|string|min:3|max:2000'],
                ['reasonText.required' => 'Un motif est obligatoire.'],
            );

            match ($this->reasonAction) {
                'return' => $service->returnForCorrection($this->liquidation, $this->reasonText),
                'reject' => $service->reject($this->liquidation, $this->reasonText),
                'refuse' => $service->refuseVisa($this->liquidation, $this->reasonText),
                'suspend' => $service->suspend($this->liquidation, $this->reasonText),
                default => null,
            };
        }, $message, 'showReasonModal', function () use ($terminal) {
            $this->reset(['reasonAction', 'reasonText']);

            if ($terminal) {
                $this->redirect(route('depense.liquidations'), navigate: true);

                return;
            }
            $this->refreshLiquidation();
        });
    }

    /** Ouvre la modale de constatation du service fait. */
    public function openServiceModal(): void
    {
        $this->authorize('liquidations.receive');
        $this->clearModalFeedback();
        $this->reset(['service_nature', 'service_period_start', 'service_period_end', 'service_blocking_reserve', 'service_reserves']);
        $this->showServiceModal = true;
    }

    public function constateService(ServiceCertificationService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('liquidations.receive');
            $data = $this->validate([
                'service_nature' => 'nullable|string|max:255',
                'service_period_start' => 'nullable|date',
                'service_period_end' => 'nullable|date',
                'service_blocking_reserve' => 'boolean',
                'service_reserves' => 'nullable|string|max:2000',
            ]);

            $service->constate($this->liquidation->commitment, [
                'nature' => $data['service_nature'] ?: null,
                'period_start' => $data['service_period_start'] ?: null,
                'period_end' => $data['service_period_end'] ?: null,
                'has_blocking_reserve' => $data['service_blocking_reserve'],
                'reserves' => $data['service_reserves'] ?: null,
                'concerned_amount' => (float) $this->liquidation->gross_amount,
            ], auth()->id());

            $this->refreshLiquidation();
        }, 'Service fait constaté.', 'showServiceModal', function () {
            $this->reset(['service_nature', 'service_period_start', 'service_period_end', 'service_blocking_reserve', 'service_reserves']);
        });
    }

    /** Certifie une constatation (habilité, distinct du constatateur — contrôle serveur). */
    public function certifyService(string $id, ServiceCertificationService $service): void
    {
        $this->authorize('liquidations.certify-service');
        $cert = ServiceCertification::query()
            ->where('commitment_id', $this->liquidation->commitment_id)
            ->findOrFail($id);
        $service->certify($cert, auth()->id());
        $this->refreshLiquidation();
        session()->flash('success', 'Service fait certifié.');
    }

    /** Ouvre la modale de calcul, préremplie avec les taux du référentiel. */
    public function openCalcModal(TaxWithholdingService $rates): void
    {
        $this->authorize('liquidations.create');
        $this->clearModalFeedback();
        $at = $this->liquidation->invoice_date ?? now();
        $this->tva_rate = (string) $rates->rate('TVA', $at);
        $this->rg_rate = (string) $rates->rate('RG', $at);
        $this->rf_rate = (string) $rates->rate('RF', $at);
        $this->rs_rate = (string) $rates->rate('RS', $at);
        $this->penalties_amount = (string) (float) $this->liquidation->penalties_amount;
        $this->penalty_cap = null;
        $this->advance_recovery = (string) (float) $this->liquidation->advances_amount;
        $this->credit_notes_amount = (string) (float) $this->liquidation->credit_notes_amount;
        $this->discounts_amount = (string) (float) $this->liquidation->discounts_amount;
        $this->showCalcModal = true;
    }

    public function recompute(LiquidationCalculationService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('liquidations.create');
            $data = $this->validate([
                'tva_rate' => 'nullable|numeric|min:0|max:100',
                'rg_rate' => 'nullable|numeric|min:0|max:100',
                'rf_rate' => 'nullable|numeric|min:0|max:100',
                'rs_rate' => 'nullable|numeric|min:0|max:100',
                'penalties_amount' => 'nullable|numeric|min:0',
                'penalty_cap' => 'nullable|numeric|min:0',
                'advance_recovery' => 'nullable|numeric|min:0',
                'credit_notes_amount' => 'nullable|numeric|min:0',
                'discounts_amount' => 'nullable|numeric|min:0',
            ]);

            $service->apply($this->liquidation, array_filter($data, fn ($v) => $v !== null && $v !== ''), auth()->id());
            $this->refreshLiquidation();
        }, 'Modification enregistrée avec succès.', 'showCalcModal');
    }

    /** Comptabilise la liquidation validée (Lot 9). */
    public function accountLiquidation(LiquidationService $service): void
    {
        $this->authorize('liquidations.validate');
        $service->account($this->liquidation, auth()->id());
        $this->refreshLiquidation();
        session()->flash('success', 'Liquidation comptabilisée.');
    }

    /** Transmet la liquidation à l'ordonnancement (Lot 9). */
    public function transmit(LiquidationService $service): void
    {
        $this->authorize('liquidations.validate');
        $service->transmit($this->liquidation, auth()->id());
        $this->refreshLiquidation();
        session()->flash('success', 'Liquidation transmise à l\'ordonnancement.');
    }

    /** Liquidation définitive : clôt le cycle de liquidation de l'engagement. */
    public function markDefinitive(LiquidationService $service): void
    {
        $this->authorize('liquidations.validate');
        $service->markDefinitive($this->liquidation, auth()->id());
        $this->refreshLiquidation();
        session()->flash('success', 'Liquidation marquée définitive — cycle de liquidation clôturé.');
    }

    public function openRectify(): void
    {
        $this->authorize('liquidations.rectify');
        $this->clearModalFeedback();
        $this->rectify_reason = '';
        $this->rectify_gross = (string) (float) $this->liquidation->gross_amount;
        $this->showRectifyModal = true;
    }

    public function confirmRectify(LiquidationService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('liquidations.rectify');
            $data = $this->validate([
                'rectify_reason' => 'required|string|min:3|max:2000',
                'rectify_gross' => 'required|numeric|min:1',
            ]);

            return $service->rectify($this->liquidation, [
                'reason' => $data['rectify_reason'],
                'gross_amount' => (float) $data['rectify_gross'],
            ], auth()->id());
        }, 'Liquidation rectifiée avec succès.', 'showRectifyModal', function ($new) {
            $this->redirect(route('depense.liquidations.show', $new), navigate: true);
        });
    }

    private function refreshLiquidation(): void
    {
        $this->liquidation->refresh();
        $this->liquidation->load(['commitment.thirdParty', 'commitment.need', 'exercise']);
    }

    public function render(LiquidationReconciliationService $reconciliation, LiquidationService $liquidations)
    {
        // Réceptions & certifications de service fait rattachées à l'engagement (Lot 3).
        $certifications = ServiceCertification::query()
            ->where('commitment_id', $this->liquidation->commitment_id)
            ->with(['constatedBy', 'certifiedBy'])
            ->latest()->get();
        $receipts = GoodsReceipt::query()
            ->where('commitment_id', $this->liquidation->commitment_id)
            ->latest()->get();

        return view('livewire.liquidations.wizard', [
            'certifications' => $certifications,
            'receipts' => $receipts,
            'reconciliation' => $reconciliation->reconcile($this->liquidation, $liquidations),
        ]);
    }
}
