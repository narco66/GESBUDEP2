<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Reports\ReportRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(ReportRegistry $registry): JsonResponse
    {
        $this->authorize('reports.view');

        $reports = $registry->all()
            ->filter(fn ($r) => auth()->user()->can($r->permission()))
            ->map(fn ($r) => [
                'code' => $r->code(),
                'title' => $r->title(),
                'description' => $r->description(),
                'category' => $r->category(),
            ])
            ->values();

        return response()->json(['data' => $reports]);
    }

    public function show(string $code, Request $request, ReportRegistry $registry): JsonResponse
    {
        $report = $registry->get($code);
        $this->authorize($report->permission());

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        $data = $registry->run($code, $exercise, 'json');

        return response()->json([
            'code' => $code,
            'title' => $report->title(),
            'exercise_id' => $exercise->id,
            'headers' => $data['headers'],
            'rows' => $data['rows'],
            'meta' => $data['meta'],
        ]);
    }
}
