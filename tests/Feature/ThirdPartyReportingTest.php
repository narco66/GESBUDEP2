<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\ThirdPartyDocumentsExpiringNotification;
use App\Reports\ReportRegistry;
use App\Services\ThirdParty\ThirdPartyDocumentService;
use App\Services\ThirdParty\ThirdPartyService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Lot 9 « Tiers » — Reporting RPT-TIERS-01, export CSV et notifications de pièces à renouveler.
 */
class ThirdPartyReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->manager = User::query()->where('username', 'gestionnaire.credits')->firstOrFail();
    }

    private function supplier(array $overrides = []): ThirdParty
    {
        return app(ThirdPartyService::class)->create(array_merge([
            'type' => 'supplier', 'legal_name' => 'Fournisseur SARL', 'status' => 'validated',
        ], $overrides), $this->admin->id);
    }

    /** Le rapport RPT-TIERS-01 est enregistré et consolide le référentiel (mesure en delta). */
    public function test_rpt_tiers_01_registered_and_generates(): void
    {
        $registry = app(ReportRegistry::class);
        $this->assertTrue($registry->all()->contains(fn ($r) => $r->code() === 'RPT-TIERS-01'));

        $report = $registry->get('RPT-TIERS-01');
        $exercise = Exercise::current();
        $before = collect($report->generate($exercise)['rows'])->firstWhere(0, 'TOTAL');

        $this->supplier();

        $after = collect($report->generate($exercise)['rows'])->firstWhere(0, 'TOTAL');
        $this->assertSame(1, (int) $after[1] - (int) $before[1]);       // colonne « Nombre »
        $this->assertSame(1, (int) $after[2] - (int) $before[2]);       // colonne « Éligibles »
    }

    /** La commande notifie les gestionnaires des pièces de tiers expirées/bientôt expirées. */
    public function test_notify_expiring_documents(): void
    {
        $tp = $this->supplier();
        app(ThirdPartyDocumentService::class)->attach($tp, ['doc_type' => 'attestation_fiscale', 'expiry_date' => now()->addDays(10)->toDateString()], null, $this->admin->id);

        Notification::fake();
        Artisan::call('tiers:notify-expiring-documents');

        Notification::assertSentTo($this->manager, ThirdPartyDocumentsExpiringNotification::class);
    }

    /** Sans pièce à renouveler, la commande n'envoie aucune notification. */
    public function test_notify_noop_when_none(): void
    {
        Notification::fake();
        Artisan::call('tiers:notify-expiring-documents');

        Notification::assertNothingSent();
    }

    /** L'export CSV renvoie l'annuaire des tiers. */
    public function test_csv_export_returns_directory(): void
    {
        $tp = $this->supplier(['code' => 'TP-EXPORT-1']);

        $response = $this->actingAs($this->admin)->get(route('referentiels.tiers.export.csv'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('TP-EXPORT-1', $response->streamedContent());
    }
}
