<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\NeedVersion;
use App\Models\User;
use App\Services\Expenditure\NeedRevisionService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\NeedValidationResetService;
use App\Services\Expenditure\NeedVersionComparisonService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Modification des besoins — Lot 5 : reprise CIBLÉE des validations (administratif = auto ; financier/PAP
 * = re-validation) et comparaison avant/après des versions.
 */
class NeedValidationResetTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $authorizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->requester = User::query()->where('username', 'initiateur')->firstOrFail();
        $this->authorizer = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    private function approvedNeed(): Need
    {
        $exercise = Exercise::current();
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $ownUnitId = app(OrganizationScopeService::class)->organizationUnitIdsFor($this->requester)[0];

        $service = app(NeedService::class);
        $need = $service->create([
            'exercise_id' => $exercise->id, 'reference' => $service->generateReference($exercise->fiscal_year),
            'organization_unit_id' => $ownUnitId, 'budget_line_id' => $line->id, 'subject' => 'Objet',
            'need_type' => 'goods', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 1, 'unit_price' => 1000]],
        ], $this->requester->id);
        $service->submit($need);
        $service->approve($need->refresh(), $this->authorizer->id);

        return $need->refresh();
    }

    private function reviseWith(Need $need, array $fields, array $changes): void
    {
        $service = app(NeedRevisionService::class);
        $mod = $service->requestRevision($need, $this->requester->id, ['reason' => 'Révision', 'fields' => $fields]);
        $service->authorizeRevision($mod, $this->authorizer->id, []);
        $service->applyRevision($need->refresh(), $this->requester->id, $changes);
    }

    /** Le service détermine la reprise selon la nature du changement. */
    public function test_reset_determination(): void
    {
        $service = app(NeedValidationResetService::class);

        $admin = $service->determine(['subject', 'observations']);
        $this->assertFalse($admin['requires_revalidation']);
        $this->assertSame('approved', $admin['target_status']);

        $financial = $service->determine(['lines']);
        $this->assertTrue($financial['requires_revalidation']);
        $this->assertSame('submitted', $financial['target_status']);
        $this->assertContains('budget_control', $financial['validations_to_reset']);
    }

    /** Révision administrative → re-validée automatiquement (reste approuvée). */
    public function test_administrative_revision_auto_revalidated(): void
    {
        $need = $this->approvedNeed();
        $this->reviseWith($need, ['subject'], ['subject' => 'Objet corrigé']);

        $this->assertSame('approved', $need->refresh()->status);
    }

    /** Révision financière (lignes/montant) → resoumission au circuit de validation. */
    public function test_financial_revision_requires_revalidation(): void
    {
        $need = $this->approvedNeed();
        $this->reviseWith($need, ['lines'], [
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 3, 'unit_price' => 1000]],
        ]);

        $need->refresh();
        $this->assertSame('submitted', $need->status);
        $this->assertSame(3000.0, (float) $need->estimated_amount);
    }

    /** La comparaison de versions produit le diff d'en-tête, de lignes et le delta de montant. */
    public function test_version_comparison(): void
    {
        $need = $this->approvedNeed();
        $this->reviseWith($need, ['lines', 'subject'], [
            'subject' => 'Nouvel objet',
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 2, 'unit_price' => 1000]],
        ]);

        $versions = NeedVersion::query()->where('need_id', $need->id)->orderBy('version_no')->get();
        $diff = app(NeedVersionComparisonService::class)->compare($versions[0], $versions[1]);

        $this->assertSame(1000.0, $diff['amount_before']);
        $this->assertSame(2000.0, $diff['amount_after']);
        $this->assertSame(1000.0, $diff['amount_delta']);
        $this->assertNotEmpty($diff['header']); // l'objet a changé
    }
}
