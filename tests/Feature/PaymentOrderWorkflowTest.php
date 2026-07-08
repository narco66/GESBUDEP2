<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Contract;
use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\PaymentOrderDecisionNotification;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 2 « Ordonnancement » — Workflow multi-niveaux, statuts, SoD, retour/rejet/refus/suspension.
 */
class PaymentOrderWorkflowTest extends TestCase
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

    private function order(float $amount = 20_000_000): PaymentOrder
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-O2-'.(++$this->seq),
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
            'reference' => 'CTR-O2-'.$this->seq, 'title' => 'Contrat', 'amount' => $amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $cmt->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $cmt->recordAccounting($c->fresh(), $this->manager->id);
        $this->actingAs($this->controller);
        $cmt->approve($c->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $liq = app(LiquidationService::class)->createFromCommitment($c->fresh(), ['gross_amount' => $amount, 'reference' => 'LIQ-O2'.$this->seq]);
        $this->actingAs($this->controller);
        app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->manager);

        return app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->manager->id);
    }

    /** Le circuit soumission → approbation → émission fonctionne. */
    public function test_submit_approve_emit(): void
    {
        $svc = app(PaymentOrderService::class);
        $order = $this->order();

        $svc->submit($order->fresh(), $this->manager->id);
        $this->assertSame('submitted', $order->fresh()->status);

        $this->actingAs($this->ordonnateur);
        $approved = $svc->approve($order->fresh(), $this->ordonnateur->id);
        $this->assertSame('approved', $approved->status);
        $this->assertSame($this->ordonnateur->id, $approved->ordonnateur_id);

        $issued = $svc->emit($approved->fresh(), $this->ordonnateur->id);
        $this->assertSame('issued', $issued->status);
    }

    /** SoD : le créateur ne peut pas approuver son propre ordonnancement. */
    public function test_maker_cannot_approve_own(): void
    {
        $order = $this->order();

        $this->expectException(ValidationException::class);
        app(PaymentOrderService::class)->approve($order->fresh(), $this->manager->id);
    }

    /** Un retour pour correction exige un motif. */
    public function test_return_requires_reason(): void
    {
        $svc = app(PaymentOrderService::class);
        $order = $this->order();
        $svc->submit($order->fresh(), $this->manager->id);

        $this->actingAs($this->ordonnateur);
        $this->expectException(ValidationException::class);
        $svc->returnForCorrection($order->fresh(), $this->ordonnateur->id, '  ');
    }

    /** Le rejet motivé notifie le gestionnaire et arrête le dossier. */
    public function test_reject_notifies_manager(): void
    {
        Notification::fake();
        $order = $this->order();

        $rejected = app(PaymentOrderService::class)->reject($order->fresh(), 'Pièces manquantes', $this->ordonnateur->id);
        $this->assertSame('rejected', $rejected->status);

        Notification::assertSentTo($this->manager, PaymentOrderDecisionNotification::class,
            fn ($n) => $n->decision === 'rejected' && $n->reference === $order->reference);
    }

    /** Refus de visa et suspension motivés changent l'état en conséquence. */
    public function test_refuse_and_suspend(): void
    {
        $svc = app(PaymentOrderService::class);
        $o1 = $this->order();
        $o2 = $this->order();

        $refused = $svc->refuseVisa($o1->fresh(), $this->ordonnateur->id, 'Calcul erroné');
        $this->assertSame('visa_refused', $refused->status);

        $suspended = $svc->suspend($o2->fresh(), $this->ordonnateur->id, 'En attente d\'un complément');
        $this->assertSame('suspended', $suspended->status);
    }

    /** Un retour puis une resoumission ramènent le dossier au contrôle. */
    public function test_returned_can_be_resubmitted(): void
    {
        $svc = app(PaymentOrderService::class);
        $order = $this->order();
        $svc->submit($order->fresh(), $this->manager->id);

        $svc->returnForCorrection($order->fresh(), $this->ordonnateur->id, 'Corriger le bénéficiaire');
        $this->assertSame('returned', $order->fresh()->status);

        $resubmitted = $svc->submit($order->fresh(), $this->manager->id);
        $this->assertSame('submitted', $resubmitted->status);
    }
}
