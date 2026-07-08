<?php

namespace App\Livewire\Budget;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\FundingSource;
use App\Models\OrganizationUnit;
use App\Models\PapItem;
use App\Services\Budget\BudgetLedgerService;
use App\Services\Budget\BudgetLineFilter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Budget par nature et ligne — GESBUDEP')]
class LinesIndex extends Component
{
    #[Url(as: 'exercice')]
    public string $exerciseId = '';

    /** Type de budget : all (consolidé, défaut) | pap | hors_pap. */
    #[Url(as: 'type')]
    public string $budgetType = 'all';

    #[Url(as: 'dept')]
    public string $departmentId = '';

    #[Url(as: 'dir')]
    public string $directionId = '';

    #[Url(as: 'svc')]
    public string $serviceId = '';

    #[Url(as: 'activite')]
    public string $papItemId = '';

    #[Url(as: 'source')]
    public string $fundingSourceId = '';

    #[Url(as: 'statut')]
    public string $status = '';

    #[Url(as: 'q')]
    public string $search = '';

    public ?string $selectedId = null;

    public function mount(): void
    {
        $this->authorize('budget.view');
        if ($this->exerciseId === '') {
            $this->exerciseId = (string) (Exercise::current()?->id ?? '');
        }
    }

    public function updated($name): void
    {
        // Réinitialise les filtres dépendants et la sélection.
        if ($name === 'departmentId') {
            $this->directionId = '';
            $this->serviceId = '';
        }
        if ($name === 'directionId') {
            $this->serviceId = '';
        }
        if (in_array($name, ['exerciseId', 'budgetType', 'departmentId', 'directionId', 'serviceId', 'papItemId', 'fundingSourceId', 'status', 'search'], true)) {
            $this->selectedId = null;
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['budgetType', 'departmentId', 'directionId', 'serviceId', 'papItemId', 'fundingSourceId', 'status', 'search', 'selectedId']);
        $this->budgetType = 'all';
    }

    public function select(string $id): void
    {
        $this->selectedId = $id;
    }

    public function render()
    {
        $ledger = app(BudgetLedgerService::class);

        $result = app(BudgetLineFilter::class)->apply($this->exportParams() + ['exercice' => $this->exerciseId]);
        $exercise = $result['exercise'];
        $version = $result['version'];
        $budget = $version?->budget;

        // Totaux consolidés de référence (non filtrés) : hors PAP / PAP / global.
        $split = $version
            ? $ledger->partitionedTotals($version->id)
            : ['hors_pap' => ['revised' => 0, 'rate' => 0], 'pap' => ['revised' => 0, 'rate' => 0], 'global' => ['revised' => 0, 'rate' => 0]];

        // Lignes filtrées (données identiques aux exports) + agrégats affichés.
        $filteredTotals = ['revised' => 0.0, 'executed' => 0.0, 'available' => 0.0, 'pap' => 0.0, 'hors_pap' => 0.0, 'count' => 0];
        $lines = $result['lines']->map(function ($line) use (&$filteredTotals) {
            $line->balances = [
                'revised' => $line->bal_revised,
                'executed' => $line->bal_executed,
                'available' => $line->bal_available,
                'reserved' => 0.0,
                'engagement_rate' => $line->bal_revised > 0 ? round($line->bal_executed / $line->bal_revised * 100, 2) : 0,
            ];
            $filteredTotals['revised'] += $line->bal_revised;
            $filteredTotals['executed'] += $line->bal_executed;
            $filteredTotals['available'] += $line->bal_available;
            $filteredTotals[$line->is_pap ? 'pap' : 'hors_pap'] += $line->bal_revised;
            $filteredTotals['count']++;

            return $line;
        });

        $selected = $this->selectedId
            ? BudgetLine::query()
                ->with(['allocation', 'economicItem', 'organizationUnit', 'fundingSource', 'papItem.rbmNode', 'ledgerEntries' => fn ($q) => $q->latest()->limit(10)])
                ->find($this->selectedId)
            : null;
        $selectedBalances = $selected ? $ledger->lineBalances($selected) : null;

        // Options des filtres.
        $exercises = Exercise::query()->orderByDesc('fiscal_year')->get(['id', 'fiscal_year']);
        $departments = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->orderBy('label')->get(['id', 'label', 'short_label']);
        $directions = $this->departmentId
            ? OrganizationUnit::query()->where('parent_id', $this->departmentId)->orderBy('label')->get(['id', 'label', 'short_label'])
            : collect();
        $services = $this->directionId
            ? OrganizationUnit::query()->where('parent_id', $this->directionId)->orderBy('label')->get(['id', 'label', 'short_label'])
            : collect();
        $papActivities = $version
            ? PapItem::query()
                ->whereIn('id', BudgetLine::query()->where('budget_version_id', $version->id)->whereNotNull('pap_item_id')->pluck('pap_item_id'))
                ->with('rbmNode')
                ->get()
                ->sortBy(fn ($i) => $i->rbmNode?->code)
                ->values()
            : collect();
        $fundingSources = FundingSource::query()->orderBy('code')->get(['id', 'code', 'label']);

        return view('livewire.budget.lines-index', [
            'exercise' => $exercise,
            'budget' => $budget,
            'version' => $version,
            'split' => $split,
            'lines' => $lines,
            'filteredTotals' => $filteredTotals,
            'selected' => $selected,
            'selectedBalances' => $selectedBalances,
            'exercises' => $exercises,
            'departments' => $departments,
            'directions' => $directions,
            'services' => $services,
            'papActivities' => $papActivities,
            'fundingSources' => $fundingSources,
            'exportParams' => $this->exportParams(),
        ]);
    }

    /** Paramètres de filtre transmis aux exports (mêmes données que l'affichage). */
    public function exportParams(): array
    {
        return array_filter([
            'exercice' => $this->exerciseId,
            'type' => $this->budgetType !== 'all' ? $this->budgetType : null,
            'dept' => $this->departmentId,
            'dir' => $this->directionId,
            'svc' => $this->serviceId,
            'activite' => $this->papItemId,
            'source' => $this->fundingSourceId,
            'statut' => $this->status,
            'q' => $this->search,
        ], fn ($v) => $v !== '' && $v !== null);
    }
}
