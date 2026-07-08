<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\ReceptionService;
use App\Services\Expenditure\ServiceCertificationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 3 « Liquidation » — Réception (quanti/quali + PV) & service fait (constatation + certification).
 */
class LiquidationReceptionTest extends TestCase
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
            'reference' => 'EB-L3-'.(++$this->seq),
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
            'reference' => 'CTR-L3-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        return $c->fresh(['lines']);
    }

    /** Contrôle quantitatif : la quantité reçue ne peut pas dépasser la quantité commandée. */
    public function test_received_cannot_exceed_ordered(): void
    {
        $c = $this->approvedCommitment(10_000_000);

        $this->expectException(ValidationException::class);
        app(ReceptionService::class)->create($c, [], [
            ['ordered_qty' => 10, 'received_qty' => 12, 'accepted_qty' => 10],
        ], $this->manager->id);
    }

    /** La réception calcule la conformité et les quantités rejetées. */
    public function test_reception_computes_conformity(): void
    {
        $c = $this->approvedCommitment(10_000_000);

        $receipt = app(ReceptionService::class)->create($c, [], [
            ['ordered_qty' => 10, 'received_qty' => 10, 'accepted_qty' => 8],
        ], $this->manager->id);

        $this->assertSame('partial', $receipt->conformity);
        $this->assertEqualsWithDelta(2, (float) $receipt->lines->first()->rejected_qty, 0.01);
    }

    /** Une réception rejetée (PV de rejet) empêche la liquidation de l'engagement. */
    public function test_rejected_reception_blocks_liquidation(): void
    {
        $c = $this->approvedCommitment(10_000_000);
        $receipt = app(ReceptionService::class)->create($c, [], [
            ['ordered_qty' => 10, 'received_qty' => 10, 'accepted_qty' => 0],
        ], $this->manager->id);
        app(ReceptionService::class)->decide($receipt, 'rejected', $this->manager->id);

        $this->expectException(ValidationException::class);
        app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => 5_000_000, 'reference' => 'LIQ-REJ']);
    }

    /** Le service fait se constate puis se certifie (certificateur distinct). */
    public function test_service_fait_constate_then_certify(): void
    {
        $c = $this->approvedCommitment(10_000_000);
        $cert = app(ServiceCertificationService::class)->constate($c, ['nature' => 'Prestation', 'concerned_amount' => 10_000_000], $this->manager->id);
        $this->assertSame('constated', $cert->status);

        $certified = app(ServiceCertificationService::class)->certify($cert->fresh(), $this->controller->id);
        $this->assertSame('certified', $certified->status);
        $this->assertSame($this->controller->id, $certified->certified_by);
    }

    /** SoD : le certificateur ne peut pas être l'agent qui a constaté le service fait. */
    public function test_certifier_must_differ_from_constateur(): void
    {
        $c = $this->approvedCommitment(10_000_000);
        $cert = app(ServiceCertificationService::class)->constate($c, [], $this->manager->id);

        $this->expectException(ValidationException::class);
        app(ServiceCertificationService::class)->certify($cert->fresh(), $this->manager->id);
    }

    /** Une réserve bloquante empêche la certification ; sa levée la débloque. */
    public function test_blocking_reserve_prevents_certification(): void
    {
        $c = $this->approvedCommitment(10_000_000);
        $svc = app(ServiceCertificationService::class);
        $cert = $svc->constate($c, ['has_blocking_reserve' => true, 'reserves' => 'Livrable incomplet'], $this->manager->id);

        try {
            $svc->certify($cert->fresh(), $this->controller->id);
            $this->fail('La certification aurait dû être bloquée par la réserve.');
        } catch (ValidationException $e) {
            // attendu
        }

        $svc->liftBlockingReserve($cert->fresh(), $this->controller->id);
        $certified = $svc->certify($cert->fresh(), $this->controller->id);
        $this->assertSame('certified', $certified->status);
    }
}
