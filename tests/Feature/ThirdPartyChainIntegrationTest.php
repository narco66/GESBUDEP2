<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use App\Services\ThirdParty\ThirdPartyRiskService;
use App\Services\ThirdParty\ThirdPartyService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 7 « Tiers » — Intégration à la chaîne : un tiers non validé/bloqué n'est ni engageable ni payable ;
 * un tiers validé l'est.
 */
class ThirdPartyChainIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private User $ordonnateur;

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
        $this->exercise = Exercise::current();
        $this->org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();
        $this->actingAs($this->manager);
    }

    private function approvedNeed(float $amount): Need
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-TP7-'.(++$this->seq),
            'organization_unit_id' => $this->org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin', 'need_type' => 'services', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => $amount, 'estimated_amount' => $amount]],
        ], $this->manager->id);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->controller);
        app(NeedService::class)->approve($need->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        return $need->fresh();
    }

    /** Un tiers bloqué ne peut pas être engagé. */
    public function test_blocked_third_party_cannot_be_engaged(): void
    {
        $need = $this->approvedNeed(10_000_000);
        $tp = app(ThirdPartyService::class)->create(['type' => 'supplier', 'legal_name' => 'Bloqué SARL', 'status' => 'active'], $this->manager->id);
        app(ThirdPartyRiskService::class)->block($tp->fresh(), ['reason' => 'Sanctions', 'block_type' => 'permanent'], $this->controller->id);

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->createFromNeed($need, $tp->id, $this->manager->id);
    }

    /** Un tiers non validé (brouillon) ne peut pas être engagé. */
    public function test_draft_third_party_cannot_be_engaged(): void
    {
        $need = $this->approvedNeed(10_000_000);
        $tp = app(ThirdPartyService::class)->create(['type' => 'supplier', 'legal_name' => 'Brouillon SARL', 'status' => 'draft'], $this->manager->id);

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->createFromNeed($need, $tp->id, $this->manager->id);
    }

    /** Un bénéficiaire VALIDÉ (et non plus seulement « actif ») est payable de bout en bout. */
    public function test_validated_beneficiary_is_payable(): void
    {
        // Le fournisseur de la chaîne passe de « actif » à « validé » (statut éligible enrichi).
        ThirdParty::query()->where('code', 'FOUR-002')->update(['status' => 'validated']);

        $order = $this->issuedOrder(10_000_000);
        $payment = app(PaymentService::class)->prepare($order->fresh(), ['amount' => 10_000_000], $this->manager->id);

        $this->assertSame('draft', $payment->status);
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
        $need = $this->approvedNeed($amount);
        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $cmt = app(CommitmentService::class);
        $c = $cmt->createFromNeed($need, $tp->id, $this->manager->id);
        $cmt->reserveAll($c->fresh(), $this->manager->id);
        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $c->third_party_id,
            'reference' => 'CTR-TP7-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-TP7'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }
}
