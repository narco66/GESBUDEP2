<?php

use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\ExerciseController;
use App\Http\Controllers\Api\ExpenditureController;
use App\Http\Controllers\Api\ErpController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\PushSubscriptionController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'version' => '1.0.0',
        'timestamp' => now()->toIso8601String(),
    ]));

    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/webhooks/{provider}', WebhookController::class)->middleware('throttle:60,1');

    Route::middleware(['auth:sanctum', 'set.api.exercise'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        Route::get('/exercises', [ExerciseController::class, 'index']);
        Route::get('/exercises/current', [ExerciseController::class, 'current']);

        Route::get('/budget/summary', [BudgetController::class, 'summary']);
        Route::get('/budget/lines', [BudgetController::class, 'lines']);

        Route::get('/needs', [ExpenditureController::class, 'needs']);
        Route::post('/needs', [ExpenditureController::class, 'storeNeed']);
        Route::get('/needs/{id}', [ExpenditureController::class, 'need']);
        Route::get('/commitments', [ExpenditureController::class, 'commitments']);
        Route::get('/commitments/{id}', [ExpenditureController::class, 'commitment']);
        Route::get('/payments', [ExpenditureController::class, 'payments']);
        Route::get('/liquidations', [ExpenditureController::class, 'liquidations']);
        Route::get('/payment-orders', [ExpenditureController::class, 'paymentOrders']);

        Route::get('/analytics/summary', [AnalyticsController::class, 'summary']);
        Route::get('/analytics/trends', [AnalyticsController::class, 'trends']);

        Route::get('/push/vapid-public-key', [PushSubscriptionController::class, 'publicKey']);
        Route::post('/push/subscribe', [PushSubscriptionController::class, 'store']);
        Route::delete('/push/subscribe', [PushSubscriptionController::class, 'destroy']);

        Route::post('/erp/sync', [ErpController::class, 'syncAll']);
        Route::post('/erp/partners/sync', [ErpController::class, 'syncPartners']);
        Route::post('/erp/payments/export', [ErpController::class, 'exportPayments']);

        Route::get('/reports', [ReportController::class, 'index']);
        Route::get('/reports/{code}', [ReportController::class, 'show']);

        Route::get('/audit-logs', [AuditController::class, 'index']);
    });
});
