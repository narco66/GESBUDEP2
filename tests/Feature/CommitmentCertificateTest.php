<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\EngagementCertificateService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Lot 8 « Engagement » — Documents PDF individuels : filigranes, archivage versionné immuable, QR.
 */
class CommitmentCertificateTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private OrganizationUnit $org;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->exercise = Exercise::current();
        $this->org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
        $this->actingAs($this->manager);
    }

    private function preparedCommitment(): Commitment
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-P8-'.(++$this->seq),
            'organization_unit_id' => $this->org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin', 'need_type' => 'services', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => 12_000_000, 'estimated_amount' => 12_000_000]],
        ], $this->manager->id);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->controller);
        app(NeedService::class)->approve($need->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $s = app(CommitmentService::class);
        $c = $s->createFromNeed($need->fresh(), $tp->id, $this->manager->id);
        $s->reserveAll($c->fresh(), $this->manager->id);
        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $c->third_party_id,
            'reference' => 'CTR-P8-'.$this->seq, 'title' => 'Contrat', 'amount' => $c->total_amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $s->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $s->recordAccounting($c->fresh(), $this->manager->id);

        return $c->fresh();
    }

    private function approved(): Commitment
    {
        $c = $this->preparedCommitment();

        return app(CommitmentService::class)->approve($c->fresh(), $this->controller->id);
    }

    /** Le filigrane des éditions non définitives reflète l'état de l'engagement. */
    public function test_provisional_watermark_label(): void
    {
        $service = app(EngagementCertificateService::class);
        $c = $this->preparedCommitment();

        $this->assertSame('PROVISOIRE', $service->provisionalWatermark($c)); // in_control
        $c->update(['status' => 'cancelled']);
        $this->assertSame('ANNULÉ', $service->provisionalWatermark($c->fresh()));
    }

    /** Une édition provisoire (non visée) produit un PDF filigrané mais n'archive rien. */
    public function test_provisional_edition_is_not_archived(): void
    {
        $service = app(EngagementCertificateService::class);
        $c = $this->preparedCommitment();

        $out = $service->download($c, $this->manager);

        $this->assertStringStartsWith('%PDF', $out['bytes']);
        $this->assertStringContainsString('provisoire', $out['filename']);
        $this->assertNull($service->archivedCertificate($c));
        $this->assertSame(0, Document::query()->count());
    }

    /** Le premier tirage d'un engagement visé archive l'original scellé (immuable) ; les suivants sont des copies. */
    public function test_official_certificate_archived_once_and_immutable(): void
    {
        $service = app(EngagementCertificateService::class);
        $c = $this->approved();

        // 1er tirage → original scellé archivé (version unique, legal_hold, stocké).
        $first = $service->download($c->fresh(), $this->controller);
        $this->assertStringContainsString('certificat-engagement-', $first['filename']);
        $this->assertStringNotContainsString('copie', $first['filename']);

        $doc = $service->archivedCertificate($c->fresh());
        $this->assertNotNull($doc);
        $this->assertTrue((bool) $doc->legal_hold);
        $version = $doc->versions()->first();
        $this->assertSame(1, (int) $version->version_no);
        $this->assertNotEmpty($version->sha256);
        Storage::disk('local')->assertExists($version->storage_key);
        $originalHash = $version->sha256;

        // 2e tirage → COPIE ; l'original reste unique et inchangé (immuable).
        $second = $service->download($c->fresh(), $this->controller);
        $this->assertStringContainsString('copie', $second['filename']);

        $this->assertSame(1, Document::query()->whereHas('documentType', fn ($q) => $q->where('code', EngagementCertificateService::TYPE_CODE))->count());
        $this->assertSame(1, $doc->fresh()->versions()->count());
        $this->assertSame($originalHash, $doc->fresh()->versions()->first()->sha256);
    }
}
