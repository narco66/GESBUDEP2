<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Services\Integration\ErpSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ErpController extends Controller
{
    public function __construct(private readonly ErpSyncService $erpSync) {}

    public function syncPartners(Request $request): JsonResponse
    {
        $this->authorize('erp.manage');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();

        return response()->json(['data' => $this->erpSync->importPartners($exercise)]);
    }

    public function exportPayments(Request $request): JsonResponse
    {
        $this->authorize('erp.manage');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();

        return response()->json(['data' => $this->erpSync->exportPayments($exercise)]);
    }

    public function syncAll(Request $request): JsonResponse
    {
        $this->authorize('erp.manage');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();

        return response()->json(['data' => $this->erpSync->syncAll($exercise)]);
    }
}
