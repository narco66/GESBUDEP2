<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Services\Integration\BankReconciliationService;
use App\Services\Integration\ErpSyncService;
use App\Services\Integration\IntegrationLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $provider,
        IntegrationLogService $integrationLog,
        BankReconciliationService $reconciliation,
        ErpSyncService $erpSync,
    ): JsonResponse {
        if ($provider === 'bank' && config('bank.webhook_secret')) {
            $signature = $request->header('X-Bank-Signature', '');
            $expected = hash_hmac('sha256', $request->getContent(), config('bank.webhook_secret'));
            if (! hash_equals($expected, $signature)) {
                return response()->json(['message' => 'Signature invalide.'], 401);
            }
        }

        if ($provider === 'erp' && config('erp.webhook_secret')) {
            $signature = $request->header('X-Erp-Signature', '');
            $expected = hash_hmac('sha256', $request->getContent(), config('erp.webhook_secret'));
            if (! hash_equals($expected, $signature)) {
                return response()->json(['message' => 'Signature ERP invalide.'], 401);
            }
        }

        $log = $integrationLog->log(
            $provider,
            'inbound',
            $request->header('X-Event-Type', 'webhook.received'),
            $request->all(),
            $request->header('X-Reference'),
        );

        try {
            $response = ['received' => true];

            if ($provider === 'bank' && $request->has('transactions')) {
                $exercise = Exercise::current();
                $result = $reconciliation->reconcileTransactions(
                    $request->input('transactions', []),
                    $exercise
                );
                $response = array_merge($response, $result);
            }

            if ($provider === 'erp' && $request->has('partners')) {
                $response = array_merge($response, $erpSync->handleInboundPartners($request->input('partners', [])));
            }

            $integrationLog->succeed($log, $response);

            return response()->json([
                'message' => 'Webhook traité.',
                'log_id' => $log->id,
                ...$response,
            ]);
        } catch (\Throwable $e) {
            $integrationLog->fail($log, $e->getMessage());

            return response()->json(['message' => 'Erreur de traitement.'], 500);
        }
    }
}
