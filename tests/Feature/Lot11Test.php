<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Integration\BankSyncService;
use App\Services\Notifications\WebPushService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Lot11Test extends TestCase
{
    use RefreshDatabase;

    public function test_bank_sync_reconciles_executed_payments(): void
    {
        $this->seed(DatabaseSeeder::class);

        $payment = Payment::query()->firstOrFail();
        $payment->update(['status' => 'executed', 'bank_reference' => 'VIR-BICEC-20260228']);

        $result = app(BankSyncService::class)->sync();

        $this->assertGreaterThanOrEqual(1, $result['transactions']);
        $this->assertGreaterThanOrEqual(1, $result['matched']);
    }

    public function test_bank_webhook_reconciles_transactions(): void
    {
        $this->seed(DatabaseSeeder::class);

        $payment = Payment::query()->firstOrFail();
        $payment->update(['status' => 'executed', 'bank_reference' => 'WH-BANK-001']);

        $this->postJson('/api/v1/webhooks/bank', [
            'transactions' => [
                ['bank_reference' => 'WH-BANK-001', 'amount' => (float) $payment->amount],
            ],
        ])->assertOk()->assertJsonPath('matched', 1);

        $this->assertSame('reconciled', $payment->fresh()->status);
    }

    public function test_push_subscription_is_stored(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'nodoua')->firstOrFail();

        $this->actingAs($user)->postJson(route('push.subscribe'), [
            'endpoint' => 'https://push.example.com/sub/abc123',
            'keys' => ['p256dh' => 'key', 'auth' => 'token'],
        ])->assertCreated();

        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $user->id,
            'endpoint' => 'https://push.example.com/sub/abc123',
        ]);
    }

    public function test_analytics_api_returns_summary(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'nodoua')->firstOrFail();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/analytics/summary')
            ->assertOk()
            ->assertJsonStructure(['data' => ['totals', 'monthly_payments', 'top_partners']]);
    }

    public function test_bi_dashboard_is_accessible(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'nodoua')->firstOrFail();

        $this->actingAs($user)->get(route('bi.analytics'))->assertOk();
    }

    public function test_web_push_service_subscribe(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'nodoua')->firstOrFail();

        $sub = app(WebPushService::class)->subscribe($user, [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/test',
            'keys' => ['p256dh' => 'test-key', 'auth' => 'test-auth'],
        ]);

        $this->assertInstanceOf(PushSubscription::class, $sub);
    }
}
