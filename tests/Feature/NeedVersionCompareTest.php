<?php

namespace Tests\Feature;

use App\Livewire\Besoins\Compare;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Document;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\NeedVersion;
use App\Models\User;
use App\Services\Expenditure\NeedRevisionService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\NeedVersionDocumentService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Modification des besoins — Lot 8 : comparaison de versions (écran) et fiche PDF versionnée archivée GED.
 */
class NeedVersionCompareTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->requester = User::query()->where('username', 'initiateur')->firstOrFail();
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    private function revisedNeed(): Need
    {
        $exercise = Exercise::current();
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $ownUnitId = app(OrganizationScopeService::class)->organizationUnitIdsFor($this->requester)[0];

        $service = app(NeedService::class);
        $need = $service->create([
            'exercise_id' => $exercise->id, 'reference' => $service->generateReference($exercise->fiscal_year),
            'organization_unit_id' => $ownUnitId, 'budget_line_id' => $line->id, 'subject' => 'Objet initial',
            'need_type' => 'goods', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 1, 'unit_price' => 1000]],
        ], $this->requester->id);
        $service->submit($need);
        $service->approve($need->refresh(), $this->admin->id);

        $revision = app(NeedRevisionService::class);
        $mod = $revision->requestRevision($need->refresh(), $this->requester->id, ['reason' => 'MAJ', 'fields' => ['subject', 'lines']]);
        $revision->authorizeRevision($mod, $this->admin->id, []);
        $revision->applyRevision($need->refresh(), $this->requester->id, [
            'subject' => 'Objet révisé',
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 2, 'unit_price' => 1000]],
        ]);

        return $need->refresh();
    }

    /** L'écran de comparaison affiche le diff entre deux versions. */
    public function test_compare_screen(): void
    {
        $need = $this->revisedNeed();

        Livewire::actingAs($this->admin)
            ->test(Compare::class, ['need' => $need])
            ->assertOk()
            ->assertSee('Champs modifiés')
            ->assertSee('Objet révisé');
    }

    /** La fiche PDF d'une version est archivée une seule fois en GED (immuable) ; tirages suivants = COPIE. */
    public function test_version_pdf_archived_once(): void
    {
        Storage::fake('local');
        $need = $this->revisedNeed();
        $version = NeedVersion::query()->where('need_id', $need->id)->orderBy('version_no')->firstOrFail();

        $service = app(NeedVersionDocumentService::class);
        $first = $service->download($version, $this->admin);
        $this->assertStringContainsString('%PDF', substr($first['bytes'], 0, 8));

        $doc = Document::query()->whereHas('links', fn ($q) => $q->where('entity_type', 'NeedVersion')->where('entity_id', $version->id))->firstOrFail();
        $this->assertTrue((bool) $doc->legal_hold);
        Storage::disk('local')->assertExists($doc->versions()->firstOrFail()->storage_key);

        $second = $service->download($version, $this->admin);
        $this->assertStringContainsString('copie', $second['filename']);
        $this->assertSame(1, Document::query()->whereHas('links', fn ($q) => $q->where('entity_type', 'NeedVersion')->where('entity_id', $version->id))->count());
    }

    /** La route PDF d'une version renvoie un PDF. */
    public function test_version_pdf_route(): void
    {
        Storage::fake('local');
        $need = $this->revisedNeed();
        $version = NeedVersion::query()->where('need_id', $need->id)->orderBy('version_no')->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('depense.besoins.version-pdf', ['need' => $need, 'version' => $version->version_no]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }
}
