<?php

namespace App\Livewire\Besoins;

use App\Models\Need;
use App\Services\Expenditure\NeedCancellationService;
use App\Services\Expenditure\NeedImpactAnalysisService;
use App\Services\Expenditure\NeedReductionService;
use App\Services\Expenditure\NeedSupplementService;
use App\Services\Security\OrganizationScopeService;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran d'ANALYSE D'IMPACT (Lot 3, §16.6) : expose, avant toute modification, l'exposition aval du
 * besoin (réservé/engagé/liquidé/ordonnancé/payé), le montant réductible, les modifications autorisées/
 * interdites et la procédure recommandée. Lecture seule ; périmètre anti-IDOR.
 */
#[Layout('layouts.app')]
#[Title('Analyse d\'impact — GESBUDEP')]
class Impact extends Component
{
    use InteractsWithModalFeedback;

    public Need $need;

    public bool $showReduceModal = false;

    public ?string $reduceAmount = null;

    public string $reduceReason = '';

    public bool $showSupplementModal = false;

    public bool $showCancelModal = false;

    public string $cancelReason = '';

    public string $supplementReason = '';

    /** @var array<int, array<string, mixed>> */
    public array $supplementLines = [];

    public function mount(Need $need, OrganizationScopeService $scope): void
    {
        $this->authorize('needs.view');
        abort_unless($scope->scopeNeeds(Need::query()->whereKey($need->id))->exists(), 403);

        $this->need = $need;
        $this->supplementLines = [['description' => '', 'quantity' => '1', 'unit_price' => '']];
    }

    public function openReduceModal(): void
    {
        $this->authorize('reduce', $this->need);
        $this->clearModalFeedback();
        $this->reset(['reduceAmount', 'reduceReason']);
        $this->showReduceModal = true;
    }

    public function openSupplementModal(): void
    {
        $this->authorize('createSupplement', $this->need);
        $this->clearModalFeedback();
        $this->supplementReason = '';
        $this->supplementLines = [['description' => '', 'quantity' => '1', 'unit_price' => '']];
        $this->showSupplementModal = true;
    }

    public function openCancelModal(): void
    {
        $this->authorize('cancel', $this->need);
        $this->clearModalFeedback();
        $this->cancelReason = '';
        $this->showCancelModal = true;
    }

    public function reduce(NeedReductionService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('reduce', $this->need);
            $this->validate(['reduceAmount' => 'required|numeric|min:0', 'reduceReason' => 'required|string|min:3|max:2000']);
            $service->reduce($this->need, auth()->id(), (float) $this->reduceAmount, $this->reduceReason);
            $this->need->refresh();
        }, 'Modification enregistrée avec succès.', 'showReduceModal', function () {
            $this->reset(['reduceAmount', 'reduceReason']);
        });
    }

    public function createSupplement(NeedSupplementService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('createSupplement', $this->need);
            $this->validate([
                'supplementReason' => 'required|string|min:3|max:2000',
                'supplementLines' => 'required|array|min:1',
                'supplementLines.*.description' => 'required|string|max:500',
                'supplementLines.*.quantity' => 'required|numeric|min:0.01',
                'supplementLines.*.unit_price' => 'required|numeric|min:0',
            ]);

            return $service->createSupplement($this->need, auth()->id(), [
                'reason' => $this->supplementReason, 'lines' => $this->supplementLines,
            ]);
        }, 'Enregistrement créé avec succès.', 'showSupplementModal', function ($supplement) {
            $this->redirectRoute('depense.besoins.edit', ['need' => $supplement->id], navigate: true);
        });
    }

    public function addSupplementLine(): void
    {
        $this->supplementLines[] = ['description' => '', 'quantity' => '1', 'unit_price' => ''];
    }

    public function cancelNeed(NeedCancellationService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('cancel', $this->need);
            $this->validate(['cancelReason' => 'required|string|min:3|max:2000']);
            $service->cancel($this->need, auth()->id(), $this->cancelReason);
            $this->need->refresh();
        }, 'Besoin annulé.', 'showCancelModal', function () {
            $this->reset(['cancelReason']);
        });
    }

    public function render(NeedImpactAnalysisService $service)
    {
        return view('livewire.besoins.impact', [
            'analysis' => $service->analyze($this->need),
        ]);
    }
}
