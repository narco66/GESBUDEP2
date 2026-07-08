<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Notifications\NeedDecisionNotification;
use App\Reports\ReportRegistry;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Lot 8 « État de Besoins » — Consolidation (reporting) & notifications de décision.
 */
class NeedReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $checker;

    private Exercise $exercise;

    private string $versionId;

    private string $xafId;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->exercise = Exercise::current();
        $this->requester = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->checker = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->versionId = Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id;
        $this->xafId = Currency::query()->where('code', 'XAF')->firstOrFail()->id;
        $this->actingAs($this->requester);
    }

    private function line(bool $pap): BudgetLine
    {
        return BudgetLine::query()
            ->where('budget_version_id', $this->versionId)
            ->where('currency_id', $this->xafId)
            ->when($pap, fn ($q) => $q->whereNotNull('pap_item_id'), fn ($q) => $q->whereNull('pap_item_id'))
            ->firstOrFail();
    }

    private function needOn(BudgetLine $bl, float $amount): Need
    {
        $org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();

        return app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-RPT-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $bl->id,
            'subject' => 'Reporting',
            'need_type' => 'goods',
            'currency_id' => $this->xafId,
            'lines' => [['item_type' => 'goods', 'description' => 'x', 'quantity' => 1, 'unit_price' => $amount, 'estimated_amount' => 0]],
        ], $this->requester->id);
    }

    private function totalRow(): array
    {
        $rows = app(ReportRegistry::class)->get('RPT-EB-01')->generate($this->exercise)['rows'];

        return collect($rows)->last(); // ligne TOTAL
    }

    /** Le rapport de consolidation agrège montants PAP / hors-PAP et fournit une ligne TOTAL. */
    public function test_consolidation_report_totals(): void
    {
        $report = app(ReportRegistry::class)->get('RPT-EB-01');
        $this->assertSame(['Structure', 'Nombre', 'Montant total', 'PAP', 'Hors-PAP', 'Mixte'], $report->generate($this->exercise)['headers']);

        $before = $this->totalRow();

        $this->needOn($this->line(true), 3_000_000);   // PAP
        $this->needOn($this->line(false), 2_000_000);  // hors-PAP

        $after = $this->totalRow();

        $this->assertSame('TOTAL', $after[0]);
        $this->assertSame($before[1] + 2, $after[1]);
        $this->assertEqualsWithDelta($before[2] + 5_000_000, $after[2], 0.01);
        $this->assertEqualsWithDelta($before[3] + 3_000_000, $after[3], 0.01, 'Montant PAP consolidé.');
        $this->assertEqualsWithDelta($before[4] + 2_000_000, $after[4], 0.01, 'Montant hors-PAP consolidé.');
    }

    /** L'approbation notifie le demandeur. */
    public function test_approval_notifies_requester(): void
    {
        Notification::fake();

        $need = $this->needOn($this->line(true), 1_000_000);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->checker);
        app(NeedService::class)->approve($need->fresh(), $this->checker->id);

        Notification::assertSentTo(
            $this->requester,
            NeedDecisionNotification::class,
            fn (NeedDecisionNotification $n) => $n->decision === 'approved' && $n->reference === $need->reference,
        );
    }

    /** Le rejet notifie le demandeur avec le motif. */
    public function test_rejection_notifies_requester_with_reason(): void
    {
        Notification::fake();

        $need = $this->needOn($this->line(false), 1_000_000);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->checker);
        app(NeedService::class)->reject($need->fresh(), $this->checker->id, 'Hors priorité.');

        Notification::assertSentTo(
            $this->requester,
            NeedDecisionNotification::class,
            fn (NeedDecisionNotification $n) => $n->decision === 'rejected' && $n->reason === 'Hors priorité.',
        );
    }

    /** Le retour pour correction notifie le demandeur. */
    public function test_return_notifies_requester(): void
    {
        Notification::fake();

        $need = $this->needOn($this->line(false), 1_000_000);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->checker);
        app(NeedService::class)->returnForCorrection($need->fresh(), $this->checker->id, 'Compléter le devis.');

        Notification::assertSentTo(
            $this->requester,
            NeedDecisionNotification::class,
            fn (NeedDecisionNotification $n) => $n->decision === 'returned',
        );
    }
}
