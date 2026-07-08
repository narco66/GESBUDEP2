<?php

namespace App\Livewire\Budget;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Réconciliation budgétaire — GESBUDEP')]
class Reconciliation extends Component
{
    public function mount(): void
    {
        $this->authorize('budget.view');
    }

    /**
     * Répartit un code budgétaire dans sa grande composante de dépense.
     */
    public static function categoryOf(string $code): string
    {
        if (str_starts_with($code, '209')) {
            return 'assises';
        }

        $prefix = substr($code, 0, 2);

        if (in_array($prefix, ['21', '23', '24'], true)) {
            return 'equipement';
        }

        if ($prefix === '63') {
            return 'dotations';
        }

        return 'fonctionnement'; // 60, 61, 64, 66, 67
    }

    public function render()
    {
        $exercise = Exercise::current();

        $budget = $exercise
            ? Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first()
            : null;
        $version = $budget?->currentVersion;

        // Détail « par nature » calculé en direct depuis les allocations.
        $categories = [
            'fonctionnement' => ['label' => 'Dépenses de fonctionnement', 'sub' => 'Personnel, biens & services, transferts, charges financières', 'color' => 'primary', 'amount' => 0.0],
            'assises' => ['label' => 'Assises statutaires et programmes', 'sub' => 'Conférences, conseils, comités (chap. 209)', 'color' => 'violet', 'amount' => 0.0],
            'dotations' => ['label' => 'Dotations spéciales', 'sub' => 'Subventions aux institutions spécialisées (chap. 63)', 'color' => 'teal', 'amount' => 0.0],
            'equipement' => ['label' => "Dépenses d'équipement", 'sub' => 'Informatique, immobilisations, mobilier (chap. 21/23/24)', 'color' => 'amber', 'amount' => 0.0],
        ];

        $lineCount = 0;
        $papProgrammes = 0.0;
        if ($version) {
            $rows = BudgetLine::query()
                ->where('budget_version_id', $version->id)
                ->with('allocation')
                ->get(['id', 'code', 'pap_item_id']);
            foreach ($rows as $line) {
                $amount = (float) ($line->allocation->revised_amount ?? 0);
                if ($line->pap_item_id !== null) {
                    // Budget rattaché au PAP (données réelles matérialisées en lignes).
                    $papProgrammes += $amount;

                    continue;
                }
                $lineCount++;
                $categories[self::categoryOf($line->code)]['amount'] += $amount;
            }
        }

        $natureTotal = array_sum(array_column($categories, 'amount'));
        $computedTotal = $natureTotal + $papProgrammes;

        // Référence du budget adopté (contrôle de cohérence).
        $ref = config('budget.reconciliation.'.($exercise?->fiscal_year));
        $totalExpenses = (float) ($ref['total_expenses'] ?? $computedTotal);
        $source = $ref['source'] ?? null;

        $coherent = abs($computedTotal - $totalExpenses) < 1;
        $gap = $computedTotal - $totalExpenses;

        return view('livewire.budget.reconciliation', [
            'exercise' => $exercise,
            'version' => $version,
            'lineCount' => $lineCount,
            'categories' => $categories,
            'natureTotal' => $natureTotal,
            'papProgrammes' => $papProgrammes,
            'totalExpenses' => $totalExpenses,
            'coherent' => $coherent,
            'gap' => $gap,
            'source' => $source,
        ]);
    }
}
