<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\OrdonnateurDelegation;
use App\Models\OrganizationUnit;
use App\Models\PaymentMandate;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 5 « Ordonnancement » — Mandat de paiement + signature contrôlée par le référentiel de délégations.
 */
class PaymentOrderMandateTest extends TestCase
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
        // On repart d'un référentiel de délégations vierge : chaque test pose exactement sa délégation.
        OrdonnateurDelegation::query()->forceDelete();
        $this->actingAs($this->manager);
    }

    private function delegation(array $overrides = []): OrdonnateurDelegation
    {
        return OrdonnateurDelegation::query()->create(array_merge([
            'reference' => 'DEL-TEST-'.(++$this->seq),
            'user_id' => $this->ordonnateur->id,
            'organization_unit_id' => null,     // global par défaut
            'ceiling_amount' => null,           // illimité par défaut
            'valid_from' => $this->exercise->fiscal_year.'-01-01',
            'valid_until' => null,
            'status' => 'active',
            'created_by' => $this->ordonnateur->id,
        ], $overrides));
    }

    private function approvedOrder(float $amount): PaymentOrder
    {
        $liq = $this->validatedLiquidation($amount);
        $svc = app(PaymentOrderService::class);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id);

        return $svc->approve($order->fresh(), $this->ordonnateur->id);
    }

    private function validatedLiquidation(float $amount): Liquidation
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-O5-'.(++$this->seq),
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
            'reference' => 'CTR-O5-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-O5'.$this->seq]);
        $this->actingAs($this->controller);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return $r;
    }

    /** Sans délégation active, la signature du mandat est bloquée. */
    public function test_sign_requires_active_delegation(): void
    {
        $svc = app(PaymentOrderService::class);
        $order = $this->approvedOrder(20_000_000);

        $this->expectException(ValidationException::class);
        $svc->sign($order->fresh(), $this->ordonnateur->id);
    }

    /** La signature produit un mandat signé, immuable, rattaché à la délégation. */
    public function test_sign_creates_immutable_mandate(): void
    {
        $svc = app(PaymentOrderService::class);
        $delegation = $this->delegation();
        $order = $this->approvedOrder(20_000_000);

        $signed = $svc->sign($order->fresh(), $this->ordonnateur->id);

        $this->assertSame('signed', $signed->status);
        $mandate = PaymentMandate::query()->where('payment_order_id', $order->id)->firstOrFail();
        $this->assertSame('signed', $mandate->status);
        $this->assertEqualsWithDelta(20_000_000, (float) $mandate->amount, 0.01);
        $this->assertSame($this->ordonnateur->id, $mandate->signatory_id);
        $this->assertSame($delegation->id, $mandate->delegation_id);
        $this->assertNotEmpty($mandate->signature_hash);
        $this->assertSame($mandate->reference, $order->fresh()->mandate_number);

        // Immuabilité : un champ de fond du mandat signé ne peut plus être modifié.
        $this->expectException(\RuntimeException::class);
        $mandate->update(['amount' => 1]);
    }

    /** Le montant du mandat au-delà du plafond de délégation bloque la signature. */
    public function test_sign_blocked_by_ceiling(): void
    {
        $svc = app(PaymentOrderService::class);
        $this->delegation(['ceiling_amount' => 5_000_000]);
        $order = $this->approvedOrder(20_000_000);

        $this->expectException(ValidationException::class);
        $svc->sign($order->fresh(), $this->ordonnateur->id);
    }

    /** Une dépense hors du périmètre couvert par la délégation bloque la signature. */
    public function test_sign_blocked_by_perimeter(): void
    {
        $svc = app(PaymentOrderService::class);
        // Structure autonome (racine distincte) non ascendante de la structure de la dépense.
        $foreign = OrganizationUnit::query()->create([
            'version_id' => $this->org->version_id,
            'type_id' => $this->org->type_id,
            'parent_id' => null,
            'code' => 'ZZZ-DEL-TEST',
            'label' => 'Structure hors périmètre',
            'status' => 'active',
        ]);
        $this->delegation(['organization_unit_id' => $foreign->id]);
        $order = $this->approvedOrder(20_000_000);

        $this->expectException(ValidationException::class);
        $svc->sign($order->fresh(), $this->ordonnateur->id);
    }

    /** Le suppléant désigné dans la délégation peut signer le mandat. */
    public function test_deputy_can_sign(): void
    {
        $svc = app(PaymentOrderService::class);
        // Délégataire = contrôleur, suppléant = ordonnateur ; l'ordonnateur signe en tant que suppléant.
        $delegation = $this->delegation(['user_id' => $this->controller->id, 'deputy_user_id' => $this->ordonnateur->id]);
        $order = $this->approvedOrder(20_000_000);

        $signed = $svc->sign($order->fresh(), $this->ordonnateur->id);

        $this->assertSame('signed', $signed->status);
        $mandate = PaymentMandate::query()->where('payment_order_id', $order->id)->firstOrFail();
        $this->assertSame($delegation->id, $mandate->delegation_id);
        $this->assertSame($this->ordonnateur->id, $mandate->signatory_id);
    }

    /** Rectifier un ordonnancement signé neutralise (remplace) son mandat — plus d'ordre de payer actif. */
    public function test_supersede_neutralizes_mandate(): void
    {
        $svc = app(PaymentOrderService::class);
        $this->delegation();
        $order = $this->approvedOrder(20_000_000);
        $svc->sign($order->fresh(), $this->ordonnateur->id);
        $svc->emit($order->fresh(), $this->ordonnateur->id);

        $svc->rectify($order->fresh(), ['reason' => 'Montant erroné', 'ordered_amount' => 15_000_000], $this->manager->id);

        $mandate = PaymentMandate::query()->where('payment_order_id', $order->id)->firstOrFail();
        $this->assertSame('superseded', $mandate->status);
    }

    /** Seul un ordonnancement approuvé peut être signé. */
    public function test_sign_requires_approved(): void
    {
        $svc = app(PaymentOrderService::class);
        $this->delegation();
        $liq = $this->validatedLiquidation(20_000_000);
        $order = $svc->createFromLiquidation($liq->fresh(), $this->manager->id); // draft

        $this->expectException(ValidationException::class);
        $svc->sign($order->fresh(), $this->ordonnateur->id);
    }
}
