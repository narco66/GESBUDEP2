<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Services\Budget\BudgetLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BudgetController extends Controller
{
    public function __construct(private readonly BudgetLedgerService $ledger) {}

    public function summary(Request $request): JsonResponse
    {
        $this->authorize('budget.view');

        $exercise = $this->resolveExercise($request);
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
        $totals = $budget?->currentVersion
            ? $this->ledger->versionTotals($budget->currentVersion->id)
            : ['adopted' => 0, 'revised' => 0, 'engaged' => 0, 'paid' => 0, 'available' => 0, 'reserved' => 0];

        return response()->json([
            'exercise_id' => $exercise->id,
            'fiscal_year' => $exercise->fiscal_year,
            'budget_code' => $budget?->code,
            'totals' => $totals,
        ]);
    }

    public function lines(Request $request): JsonResponse
    {
        $this->authorize('budget.view');

        $exercise = $this->resolveExercise($request);
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
        if (! $budget?->currentVersion) {
            return response()->json(['data' => []]);
        }

        $lines = BudgetLine::query()
            ->where('budget_version_id', $budget->currentVersion->id)
            ->with(['organizationUnit:id,code,short_label', 'economicItem:id,code,label'])
            ->orderBy('code')
            ->get()
            ->map(function ($line) {
                $b = $this->ledger->lineBalances($line);

                return [
                    'id' => $line->id,
                    'code' => $line->code,
                    'label' => $line->label,
                    'structure' => $line->organizationUnit?->short_label,
                    'economic_code' => $line->economicItem?->code,
                    'revised' => $b['revised'],
                    'engaged' => $b['engaged'],
                    'paid' => $b['paid'],
                    'available' => $b['available'],
                    'engagement_rate' => $b['engagement_rate'],
                ];
            });

        return response()->json(['data' => $lines]);
    }

    private function resolveExercise(Request $request): ?Exercise
    {
        return $request->attributes->get('current_exercise') ?? Exercise::current();
    }
}
