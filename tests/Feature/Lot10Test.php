<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use App\Services\Security\MfaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class Lot10Test extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_creates_integration_log(): void
    {
        $this->postJson('/api/v1/webhooks/erp', [
            'event' => 'payment.confirmed',
            'reference' => 'TEST-001',
        ], ['X-Event-Type' => 'payment.confirmed', 'X-Reference' => 'TEST-001'])
            ->assertOk()
            ->assertJsonStructure(['log_id']);

        $this->assertDatabaseHas('integration_logs', [
            'provider' => 'erp',
            'event_type' => 'payment.confirmed',
            'status' => 'success',
        ]);
    }

    public function test_api_login_requires_mfa_when_enabled(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::query()->where('username', 'nodoua')->firstOrFail();
        $secret = app(MfaService::class)->generateSecret();
        $user->update([
            'mfa_enabled' => true,
            'mfa_secret' => Crypt::encryptString($secret),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'narcisse.odoua@ceeac.int',
            'password' => 'GESBUDEP2026!',
        ])
            ->assertStatus(403)
            ->assertJson(['mfa_required' => true]);
    }

    public function test_bank_statement_import_reconciles_matching_payment(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $payment = Payment::query()->firstOrFail();
        $payment->update(['bank_reference' => 'BNK-TEST-2026-001', 'status' => 'executed']);

        $csv = "reference,montant\nBNK-TEST-2026-001,{$payment->amount}\n";
        $file = UploadedFile::fake()->createWithContent('releve.csv', $csv);

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Livewire\Administration\BankImport::class)
            ->set('statementFile', $file)
            ->call('import')
            ->assertSet('result.matched', 1);
        $this->assertSame('reconciled', $payment->fresh()->status);
    }

    public function test_profile_page_is_accessible(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'nodoua')->firstOrFail();

        $this->actingAs($user)
            ->get(route('profile'))
            ->assertOk();
    }
}
