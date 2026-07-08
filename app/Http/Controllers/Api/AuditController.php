<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('audit.view');

        $query = AuditLog::query()->with('user:id,display_name,email')->latest('occurred_at');

        if ($request->query('entity_type')) {
            $query->where('entity_type', $request->query('entity_type'));
        }

        if ($request->query('action')) {
            $query->where('action', $request->query('action'));
        }

        if ($exercise = $request->attributes->get('current_exercise')) {
            $query->where('exercise_id', $exercise->id);
        }

        return response()->json(
            $query->paginate(min((int) $request->query('per_page', 30), 100))
        );
    }
}
