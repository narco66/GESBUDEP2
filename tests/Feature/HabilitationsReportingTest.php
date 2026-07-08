<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Notifications\DelegationsExpiringNotification;
use App\Reports\ReportRegistry;
use App\Services\Security\DelegationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Rôles/habilitations CEEAC — Lot 9 : rapport consolidé RPT-HAB-01 et rappel d'échéance des délégations.
 */
class HabilitationsReportingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function user(): User
    {
        return User::query()->create([
            'username' => 'u-'.uniqid(), 'email' => uniqid().'@ceeac.int',
            'display_name' => 'Test', 'password' => Hash::make('x'), 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }

    /** Le rapport RPT-HAB-01 est enregistré et produit l'annuaire des rôles. */
    public function test_report_is_registered_and_generates(): void
    {
        $report = app(ReportRegistry::class)->get('RPT-HAB-01');
        $this->assertSame('Habilitations & sécurité', $report->title());

        $data = $report->generate(Exercise::current());

        $this->assertCount(7, $data['headers']);
        $this->assertNotEmpty($data['rows']);
        $this->assertSame('TOTAL', end($data['rows'])[0]);
        $this->assertArrayHasKey('Délégations actives', $data['meta']);
        $this->assertArrayHasKey('Accès refusés (30 j)', $data['meta']);

        // Un rôle CEEAC connu figure dans l'annuaire.
        $roles = array_map(fn ($r) => $r[0], $data['rows']);
        $this->assertContains('controleur-financier', $roles);
    }

    /** La commande notifie les gestionnaires quand une délégation approche de l'échéance. */
    public function test_command_notifies_on_expiring_delegation(): void
    {
        $delegator = $this->user();
        $delegator->assignRole('controleur-financier');
        $delegate = $this->user();

        app(DelegationService::class)->grant($delegator, $delegate, 'controleur-financier', [
            'end_at' => now()->addDays(5)->toDateString(),
        ]);

        Notification::fake();
        $this->assertSame(0, Artisan::call('habilitations:notify-expiring-delegations'));

        $manager = User::query()->where('username', 'nodoua')->firstOrFail(); // administrateur ⇒ delegations.manage
        Notification::assertSentTo($manager, DelegationsExpiringNotification::class);
    }

    /** Sans échéance proche, la commande réussit sans notifier. */
    public function test_command_succeeds_without_expiring(): void
    {
        Notification::fake();
        $this->assertSame(0, Artisan::call('habilitations:notify-expiring-delegations'));
        Notification::assertNothingSent();
    }
}
