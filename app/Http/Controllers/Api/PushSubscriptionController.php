<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Notifications\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function publicKey(WebPushService $webPush): JsonResponse
    {
        return response()->json([
            'public_key' => $webPush->publicKey(),
            'configured' => $webPush->isConfigured(),
        ]);
    }

    public function store(Request $request, WebPushService $webPush): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => 'required|url|max:500',
            'keys' => 'required|array',
            'keys.p256dh' => 'required|string',
            'keys.auth' => 'required|string',
        ]);

        $webPush->subscribe($request->user(), $data);

        return response()->json(['message' => 'Abonnement push enregistré.'], 201);
    }

    public function destroy(Request $request, WebPushService $webPush): JsonResponse
    {
        $data = $request->validate(['endpoint' => 'required|url|max:500']);
        $webPush->unsubscribe($request->user(), $data['endpoint']);

        return response()->json(['message' => 'Abonnement supprimé.']);
    }
}
