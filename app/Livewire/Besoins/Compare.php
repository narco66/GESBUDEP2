<?php

namespace App\Livewire\Besoins;

use App\Models\Need;
use App\Services\Expenditure\NeedVersionComparisonService;
use App\Services\Security\OrganizationScopeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran de COMPARAISON DE VERSIONS (Lot 8, §16.5). Affiche le diff avant/après entre deux versions
 * figées d'une expression de besoins : champs modifiés (ancienne/nouvelle valeur), lignes ajoutées/
 * modifiées/supprimées et delta de montant. Périmètre anti-IDOR + permission needs.compare-versions.
 */
#[Layout('layouts.app')]
#[Title('Comparaison de versions — GESBUDEP')]
class Compare extends Component
{
    public Need $need;

    public ?int $fromNo = null;

    public ?int $toNo = null;

    public function mount(Need $need, OrganizationScopeService $scope): void
    {
        $this->authorize('compareVersions', $need);
        abort_unless($scope->scopeNeeds(Need::query()->whereKey($need->id))->exists(), 403);

        $this->need = $need;

        $versions = $need->versions()->pluck('version_no')->sort()->values();
        $this->toNo = $versions->last();
        $this->fromNo = $versions->count() > 1 ? $versions[$versions->count() - 2] : $versions->first();
    }

    public function render(NeedVersionComparisonService $comparison)
    {
        $versions = $this->need->versions()->orderBy('version_no')->get();
        $from = $versions->firstWhere('version_no', $this->fromNo);
        $to = $versions->firstWhere('version_no', $this->toNo);

        $diff = ($from && $to)
            ? $comparison->compare($from->load('lines'), $to->load('lines'))
            : null;

        return view('livewire.besoins.compare', [
            'versions' => $versions,
            'from' => $from,
            'to' => $to,
            'diff' => $diff,
        ]);
    }
}
