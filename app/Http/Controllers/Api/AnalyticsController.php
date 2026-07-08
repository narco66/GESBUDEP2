<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Services\Analytics\BiAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    public function __construct(private readonly BiAnalyticsService $analytics) {}

    public function summary(Request $request): JsonResponse
    {
        $this->authorize('bi.view');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        return response()->json(['data' => $this->analytics->summary($exercise)]);
    }

    public function trends(Request $request): JsonResponse
    {
        $this->authorize('bi.view');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        return response()->json([
            'data' => [
                'monthly_payments' => $this->analytics->monthlyPaymentTrend($exercise),
                'top_partners' => $this->analytics->topThirdParties($exercise),
                'by_funding_source' => $this->analytics->executionByFundingSource($exercise),
            ],
        ]);
    }
}
