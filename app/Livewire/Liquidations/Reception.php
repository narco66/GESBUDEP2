<?php

namespace App\Livewire\Liquidations;

use App\Models\Liquidation;
use App\Services\Expenditure\ReceptionService;
use App\Services\Security\OrganizationScopeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran de RÉCEPTION multi-lignes (Lot 7) : réception quantitative/qualitative d'une livraison
 * rattachée à l'engagement de la liquidation, avec prononcé du procès-verbal (provisoire / définitif /
 * avec réserves / rejet). Les lignes sont préremplies à partir des lignes de l'engagement.
 */
#[Layout('layouts.app')]
#[Title('Réception — GESBUDEP')]
class Reception extends Component
{
    public Liquidation $liquidation;

    public string $reception_type = 'provisional';

    public string $reception_date = '';

    public string $location = '';

    public string $decision = 'provisional';

    public string $reserves = '';

    /** @var array<int, array<string, mixed>> */
    public array $lines = [];

    public function mount(Liquidation $liquidation): void
    {
        $this->authorize('liquidations.receive');

        // Périmètre organisationnel : liquidation hors périmètre inaccessible (anti-IDOR).
        $inScope = app(OrganizationScopeService::class)
            ->scopeLiquidations(Liquidation::query())
            ->whereKey($liquidation->getKey())
            ->exists();
        abort_unless($inScope, 404);

        $this->liquidation = $liquidation->load('commitment.lines');
        $this->reception_date = now()->toDateString();

        // Préremplissage des lignes depuis les lignes de l'engagement (quantité par défaut = 1).
        foreach ($this->liquidation->commitment->lines as $line) {
            $this->lines[] = [
                'commitment_line_id' => $line->id,
                'description' => $line->description ?? 'Ligne',
                'ordered_qty' => 1,
                'received_qty' => 1,
                'accepted_qty' => 1,
                'unit_price' => (float) $line->amount,
            ];
        }
    }

    public function save(ReceptionService $service): void
    {
        $this->authorize('liquidations.receive');

        $this->validate([
            'reception_type' => 'required|in:provisional,final,partial',
            'reception_date' => 'required|date',
            'location' => 'nullable|string|max:255',
            'decision' => 'required|in:provisional,final,reserves,rejected',
            'reserves' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1',
            'lines.*.ordered_qty' => 'numeric|min:0',
            'lines.*.received_qty' => 'numeric|min:0',
            'lines.*.accepted_qty' => 'numeric|min:0',
            'lines.*.unit_price' => 'numeric|min:0',
        ], [], [
            'lines.*.received_qty' => 'quantité reçue',
            'lines.*.accepted_qty' => 'quantité acceptée',
        ]);

        $receipt = $service->create($this->liquidation->commitment, [
            'reception_type' => $this->reception_type,
            'reception_date' => $this->reception_date,
            'location' => $this->location ?: null,
            'liquidation_id' => $this->liquidation->id,
        ], $this->lines, auth()->id());

        $service->decide($receipt, $this->decision, auth()->id(), $this->reserves ?: null);

        session()->flash('success', 'Réception enregistrée ('.$this->decision.').');
        $this->redirect(route('depense.liquidations.show', $this->liquidation), navigate: true);
    }

    public function render()
    {
        return view('livewire.liquidations.reception');
    }
}
