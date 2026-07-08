<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationDocumentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Lot 8 « Liquidation » — Fiche PDF : filigrane, archivage GED versionné immuable, QR.
 */
class LiquidationDocumentTest extends TestCase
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

    private function liquidation(float $amount = 20_000_000): Liquidation
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-L8-'.(++$this->seq),
            'organization_unit_id' => $this->org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin', 'need_type' => 'services', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => $amount, 'estimated_amount' => $amount]],
        ], $this->manager->id);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->controller);
        app(NeedService::class)->approve($need->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $cmt = app(CommitmentService::class);
        $c = $cmt->createFromNeed($need->fresh(), $tp->id, $this->manager->id);
        $cmt->reserveAll($c->fresh(), $this->manager->id);
        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $c->third_party_id,
            'reference' => 'CTR-L8-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        return app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-D'.$this->seq]);
    }

    private function validated(): Liquidation
    {
        $liq = $this->liquidation();
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Le filigrane des éditions non validées reflète l'état de la liquidation. */
    public function test_provisional_watermark_label(): void
    {
        $service = app(LiquidationDocumentService::class);
        $liq = $this->liquidation();
        $this->assertSame('PROVISOIRE', $service->provisionalWatermark($liq));
        $liq->update(['status' => 'suspended']);
        $this->assertSame('SUSPENDU', $service->provisionalWatermark($liq->fresh()));
    }

    /** Une édition provisoire produit un PDF filigrané non archivé. */
    public function test_provisional_edition_is_not_archived(): void
    {
        $service = app(LiquidationDocumentService::class);
        $out = $service->download($this->liquidation(), $this->manager);

        $this->assertStringStartsWith('%PDF', $out['bytes']);
        $this->assertStringContainsString('provisoire', $out['filename']);
        $this->assertSame(0, Document::query()->count());
    }

    /** Le premier tirage d'une liquidation validée archive la fiche scellée (immuable) ; les suivants sont des copies. */
    public function test_official_sheet_archived_once_and_immutable(): void
    {
        $service = app(LiquidationDocumentService::class);
        $liq = $this->validated();

        $first = $service->download($liq->fresh(), $this->controller);
        $this->assertStringContainsString('fiche-liquidation-', $first['filename']);
        $this->assertStringNotContainsString('copie', $first['filename']);

        $doc = $service->archivedSheet($liq->fresh());
        $this->assertNotNull($doc);
        $this->assertTrue((bool) $doc->legal_hold);
        $version = $doc->versions()->first();
        $this->assertSame(1, (int) $version->version_no);
        Storage::disk('local')->assertExists($version->storage_key);
        $hash = $version->sha256;

        $second = $service->download($liq->fresh(), $this->controller);
        $this->assertStringContainsString('copie', $second['filename']);

        $this->assertSame(1, Document::query()->whereHas('documentType', fn ($q) => $q->where('code', LiquidationDocumentService::TYPE_CODE))->count());
        $this->assertSame(1, $doc->fresh()->versions()->count());
        $this->assertSame($hash, $doc->fresh()->versions()->first()->sha256);
    }
}
