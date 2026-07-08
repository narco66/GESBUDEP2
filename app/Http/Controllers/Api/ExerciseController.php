<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExerciseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('exercises.manage');

        $exercises = Exercise::query()
            ->orderByDesc('fiscal_year')
            ->get(['id', 'code', 'fiscal_year', 'label', 'status', 'is_current', 'start_date', 'end_date']);

        return response()->json(['data' => $exercises]);
    }

    public function current(Request $request): JsonResponse
    {
        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();

        if (! $exercise) {
            return response()->json(['message' => 'Aucun exercice courant.'], 404);
        }

        return response()->json(['data' => $exercise->only([
            'id', 'code', 'fiscal_year', 'label', 'status', 'is_current', 'start_date', 'end_date',
        ])]);
    }
}
