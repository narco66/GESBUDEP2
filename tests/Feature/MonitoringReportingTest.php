<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Exercise;
use App\Models\User;
use App\Reports\ReportRegistry;
use App\Services\Monitoring\MonitoringReportDocumentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Module « Reporting » — Lot 8 : nouveaux rapports au catalogue + édition PDF filigranée archivée en GED.
 */
class MonitoringReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    /** Les trois rapports du module sont enregistrés et génèrent des données structurées. */
    public function test_reports_registered(): void
    {
        $registry = app(ReportRegistry::class);
        $exercise = Exercise::current();

        foreach (['RPT-SUIVI-01', 'RPT-RAP-01', 'RPT-ANO-01'] as $code) {
            $this->assertTrue($registry->all()->contains(fn ($r) => $r->code() === $code), "{$code} doit être au catalogue.");
            $data = $registry->get($code)->generate($exercise);
            $this->assertArrayHasKey('headers', $data);
            $this->assertNotEmpty($data['rows']);
            $this->assertSame('TOTAL', end($data['rows'])[0]);
        }
    }

    /** L'édition PDF archive UNE SEULE FOIS dans la GED (immuable, scellée) ; les tirages suivants sont des COPIES. */
    public function test_report_pdf_archived_once_in_ged(): void
    {
        Storage::fake('local');
        $service = app(MonitoringReportDocumentService::class);
        $exercise = Exercise::current();

        $first = $service->download('RPT-SUIVI-01', $exercise, $this->admin);
        $this->assertStringContainsString('%PDF', substr($first['bytes'], 0, 8));

        $doc = Document::query()->where('title', 'like', 'Situation de suivi%')->firstOrFail();
        $this->assertTrue((bool) $doc->legal_hold);
        $this->assertSame(1, $doc->versions()->count());
        $version = $doc->versions()->firstOrFail();
        $this->assertNotEmpty($version->sha256);
        Storage::disk('local')->assertExists($version->storage_key);

        // La version scellée est immuable.
        $this->expectException(\RuntimeException::class);
        $version->update(['storage_key' => 'tampered']);
    }

    /** Un second tirage ne crée pas de second document (archive-once → COPIE). */
    public function test_second_download_is_copy(): void
    {
        Storage::fake('local');
        $service = app(MonitoringReportDocumentService::class);
        $exercise = Exercise::current();

        $service->download('RPT-RAP-01', $exercise, $this->admin);
        $second = $service->download('RPT-RAP-01', $exercise, $this->admin);

        $this->assertStringContainsString('copie', $second['filename']);
        $this->assertSame(1, Document::query()->whereHas('links', fn ($q) => $q->where('relation_type', 'RPT-RAP-01'))->count());
    }

    /** La route d'archivage PDF renvoie un PDF pour un utilisateur habilité. */
    public function test_archive_route_returns_pdf(): void
    {
        Storage::fake('local');

        $response = $this->actingAs($this->admin)->get(route('reporting.archive.pdf', ['code' => 'RPT-ANO-01']));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }
}
