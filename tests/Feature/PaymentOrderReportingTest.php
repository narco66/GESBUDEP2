<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrganizationUnit;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\PendingAccountingChargeNotification;
use App\Reports\ReportRegistry;
use App\Services\Expenditure\AccountingTransmissionService;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Lot 9 « Ordonnancement » — Reporting RPT-ORD-01 + notifications de mandats en attente de prise en charge.
 */
class PaymentOrderReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private User $ordonnateur;

    private User $accountant;

    private OrganizationUnit $org;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->ordonnateur = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'ordonnateur'))->firstOrFail();
        $this->accountant = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'comptable'))->firstOrFail();
        $this->exercise = Exercise::current();
        $this->org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
        $this->actingAs($this->manager);
    }

    private function issuedOrder(float $amount): PaymentOrder
    {
        $liq = $this->validatedLiquidation($amount);
        $svc = app(PaymentOrderService::class);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id);
        $svc->approve($order->fresh(), $this->ordonnateur->id);

        return $svc->emit($order->fresh(), $this->ordonnateur->id);
    }

    private function validatedLiquidation(float $amount): Liquidation
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-O9-'.(++$this->seq),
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
            'reference' => 'CTR-O9-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-O9'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Le rapport RPT-ORD-01 est enregistré et consolide les ordonnancements actifs. */
    public function test_rpt_ord_01_registered_and_generates(): void
    {
        $registry = app(ReportRegistry::class);
        $this->assertTrue($registry->all()->contains(fn ($r) => $r->code() === 'RPT-ORD-01'));

        $report = $registry->get('RPT-ORD-01');
        // Base de référence (le socle seedé peut déjà contenir des ordonnancements) : on mesure le delta.
        $before = collect($report->generate($this->exercise)['rows'])->firstWhere(0, 'TOTAL');

        $this->issuedOrder(10_000_000);

        $data = $report->generate($this->exercise);
        $this->assertSame('Consolidation des ordonnancements', $report->title());
        $after = collect($data['rows'])->firstWhere(0, 'TOTAL');
        $this->assertNotNull($after);
        $this->assertEqualsWithDelta(10_000_000, (float) $after[2] - (float) $before[2], 0.01); // colonne « Ordonnancé »
        $this->assertEqualsWithDelta(10_000_000, (float) $after[3] - (float) $before[3], 0.01); // colonne « Émis »
    }

    /** La commande notifie les Agents comptables des mandats transmis en attente de prise en charge. */
    public function test_notify_pending_charge_sends_to_accountants(): void
    {
        $svc = app(AccountingTransmissionService::class);
        $order = $this->issuedOrder(10_000_000);
        $svc->transmit($svc->createBatch([$order->id], $this->ordonnateur->id)->fresh(), $this->ordonnateur->id);
        $this->assertSame('transmitted', $order->fresh()->status);

        Notification::fake();
        Artisan::call('ordonnancements:notify-pending-charge');

        Notification::assertSentTo($this->accountant, PendingAccountingChargeNotification::class);
    }

    /** Sans mandat en attente, la commande n'envoie aucune notification. */
    public function test_notify_pending_charge_noop_when_empty(): void
    {
        // Neutralise tout ordonnancement en transit du socle seedé (update builder : sans événement modèle).
        PaymentOrder::query()->whereIn('status', ['transmitted', 'received', 'accounting_control'])->update(['status' => 'draft']);

        Notification::fake();
        Artisan::call('ordonnancements:notify-pending-charge');

        Notification::assertNothingSent();
    }
}
