<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\ServiceToLiquidateNotification;
use App\Reports\LiquidationsConsolidationReport;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\ServiceCertificationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 9 « Liquidation » — Comptabilisation, transmission, reporting, notifications.
 */
class LiquidationChainReportingTest extends TestCase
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
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->exercise = Exercise::current();
        $this->org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
        $this->actingAs($this->manager);
    }

    private function approvedCommitment(float $amount): Commitment
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-L9-'.(++$this->seq),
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
            'reference' => 'CTR-L9-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        return $c->fresh();
    }

    private function validated(float $amount = 20_000_000): Liquidation
    {
        $svc = app(LiquidationService::class);
        $liq = $svc->createFromCommitment($this->approvedCommitment($amount)->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-R'.(++$this->seq)]);
        $this->actingAs($this->controller);
        $r = $svc->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Comptabilisation puis transmission (anti double transmission). */
    public function test_account_then_transmit(): void
    {
        $svc = app(LiquidationService::class);
        $liq = $this->validated();

        $accounted = $svc->account($liq->fresh(), $this->controller->id);
        $this->assertSame('accounted', $accounted->status);
        $this->assertNotNull($accounted->accounted_at);

        $transmitted = $svc->transmit($accounted->fresh(), $this->controller->id);
        $this->assertSame('transmitted', $transmitted->status);
        $this->assertNotNull($transmitted->transmitted_at);

        $this->expectException(ValidationException::class);
        $svc->transmit($transmitted->fresh(), $this->controller->id);
    }

    /** Une liquidation transmise reste ordonnançable (chaîne préservée). */
    public function test_transmitted_liquidation_can_be_ordered(): void
    {
        $svc = app(LiquidationService::class);
        $liq = $this->validated(20_000_000);
        $svc->transmit($liq->fresh(), $this->controller->id);

        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->controller->id);
        $this->assertNotNull($order);
        $this->assertEqualsWithDelta(20_000_000, (float) $order->ordered_amount, 0.01);
    }

    /** Le rapport de consolidation agrège net et retenues des liquidations. */
    public function test_consolidation_report_aggregates(): void
    {
        $report = app(LiquidationsConsolidationReport::class);
        $total = fn (array $r): array => collect($r['rows'])->firstWhere(0, 'TOTAL');
        $before = $total($report->generate($this->exercise));

        $this->validated(30_000_000);

        $after = $total($report->generate($this->exercise));
        $this->assertSame(['Structure', 'Nombre', 'Brut', 'Retenues', 'Net à payer', 'Validé (net)'], $report->generate($this->exercise)['headers']);
        $this->assertSame(1, $after[1] - $before[1]);
        $this->assertEqualsWithDelta(30_000_000, $after[4] - $before[4], 0.01); // net à payer +30 M
    }

    /** Le command alerte le gestionnaire des services faits certifiés non liquidés. */
    public function test_notify_services_to_liquidate(): void
    {
        Notification::fake();
        $c = $this->approvedCommitment(10_000_000);

        // Service fait constaté puis certifié, SANS liquidation.
        $cert = app(ServiceCertificationService::class)->constate($c, ['nature' => 'Prestation'], $this->manager->id);
        app(ServiceCertificationService::class)->certify($cert->fresh(), $this->controller->id);

        $this->artisan('liquidations:notify-services-to-liquidate')->assertSuccessful();

        Notification::assertSentTo($this->manager, ServiceToLiquidateNotification::class,
            fn ($n) => $n->commitmentReference === $c->reference);
    }
}
