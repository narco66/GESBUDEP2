<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLedgerEntry;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\CreditReservation;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\StatusHistory;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Budget\BudgetLedgerService;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\LiquidationService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\PaymentOrderService;
use App\Services\Expenditure\PaymentService;
use App\Services\Workflow\WorkflowCoordinator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Non-régression des invariants d'intégrité de la chaîne de la dépense :
 *   - payé ≤ ordonnancé ≤ liquidé ≤ engagé, et 1 besoin → 1 engagement (points critiques #1/#2/#3) ;
 *   - Lot 1 : atomicité (transactions) + posting unique + traçabilité paiement ;
 *   - Lot 2 : annulation d'engagement libérant la réservation ;
 *   - Lot 3 : séparation des fonctions par document (initiateur ≠ contrôleur).
 *
 * Modèle deux acteurs : $user (maker) initie, $checker (contrôleur) vise/valide/émet.
 */
class ExpenditureChainIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $checker;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->user = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->checker = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->exercise = Exercise::current();
        $this->actingAs($this->user);
    }

    /** #2 — Un besoin approuvé ne peut produire qu'un seul engagement. */
    public function test_need_yields_single_commitment(): void
    {
        $need = $this->approvedNeed(50_000_000);
        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();

        app(CommitmentService::class)->createFromNeed($need->fresh(), $tp->id, $this->user->id);

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->createFromNeed($need->fresh(), $tp->id, $this->user->id);
    }

    /** #1 — La somme des liquidations ne peut pas dépasser l'engagement. */
    public function test_cumulative_liquidation_cannot_exceed_commitment(): void
    {
        $commitment = $this->approvedCommitment(100_000_000);
        $liq = app(LiquidationService::class);

        $liq->createFromCommitment($commitment, ['gross_amount' => 100_000_000, 'reference' => 'LIQ-A']);

        $this->expectException(ValidationException::class);
        $liq->createFromCommitment($commitment->fresh(), ['gross_amount' => 1_000_000, 'reference' => 'LIQ-B']);
    }

    /** #1 — Les liquidations partielles sont autorisées jusqu'au montant engagé, pas au-delà. */
    public function test_partial_liquidations_allowed_up_to_commitment(): void
    {
        $commitment = $this->approvedCommitment(100_000_000);
        $liq = app(LiquidationService::class);

        $a = $liq->createFromCommitment($commitment, ['gross_amount' => 60_000_000, 'reference' => 'LIQ-P1']);
        $b = $liq->createFromCommitment($commitment->fresh(), ['gross_amount' => 40_000_000, 'reference' => 'LIQ-P2']);

        $this->assertEqualsWithDelta(60_000_000, (float) $a->net_amount, 0.01);
        $this->assertEqualsWithDelta(40_000_000, (float) $b->net_amount, 0.01);

        $this->expectException(ValidationException::class);
        $liq->createFromCommitment($commitment->fresh(), ['gross_amount' => 1_000_000, 'reference' => 'LIQ-P3']);
    }

    /** #3 — Le cumul des paiements ne peut pas dépasser le montant ordonnancé. */
    public function test_payment_cannot_exceed_ordered_amount(): void
    {
        $commitment = $this->approvedCommitment(80_000_000);
        $liq = app(LiquidationService::class)->createFromCommitment($commitment, ['gross_amount' => 80_000_000, 'reference' => 'LIQ-PAY']);
        $this->validateAsChecker($liq);
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->user->id);
        $this->emitAsChecker($order);

        app(PaymentService::class)->execute($order->fresh(), ['amount' => 80_000_000], $this->user->id);

        $this->expectException(ValidationException::class);
        app(PaymentService::class)->execute($order->fresh(), ['amount' => 1_000_000], $this->user->id);
    }

    /** #1 (bout en bout) — le total payé ne dépasse jamais l'engagé. */
    public function test_chain_preserves_paid_le_committed(): void
    {
        $commitment = $this->approvedCommitment(100_000_000);
        $liq = app(LiquidationService::class);

        $l1 = $liq->createFromCommitment($commitment, ['gross_amount' => 100_000_000, 'reference' => 'LIQ-E1']);
        $this->validateAsChecker($l1);
        // Deuxième liquidation impossible : le solde liquidable est nul.
        try {
            $liq->createFromCommitment($commitment->fresh(), ['gross_amount' => 100_000_000, 'reference' => 'LIQ-E2']);
            $this->fail('Une seconde liquidation au plafond aurait dû être refusée.');
        } catch (ValidationException $e) {
            // attendu
        }

        $totalLiquidated = (float) $commitment->liquidations()->whereNotIn('status', ['rejected', 'cancelled'])->sum('net_amount');
        $this->assertLessThanOrEqual((float) $commitment->total_amount, $totalLiquidated);
    }

    /** Lot 1 #4 — le visa poste l'écriture d'engagement exactement une fois (pas de double-posting). */
    public function test_approve_posts_engagement_exactly_once(): void
    {
        $commitment = $this->approvedCommitment(50_000_000);

        $count = BudgetLedgerEntry::query()
            ->where('source_type', Commitment::class)
            ->where('source_id', $commitment->id)
            ->where('entry_type', 'engagement')
            ->count();
        $this->assertSame(1, $count);

        // Un second visa est refusé (statut déjà visé) : aucune seconde écriture possible.
        $this->expectException(ValidationException::class);
        $this->actingAs($this->checker);
        app(CommitmentService::class)->approve($commitment->fresh(), $this->checker->id);
    }

    /** Lot 1 M1 — l'étape monétaire (paiement) laisse une trace d'historique de statut. */
    public function test_payment_execute_records_status_history(): void
    {
        $commitment = $this->approvedCommitment(40_000_000);
        $liq = app(LiquidationService::class)->createFromCommitment($commitment, ['gross_amount' => 40_000_000, 'reference' => 'LIQ-SH']);
        $this->validateAsChecker($liq);
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->user->id);
        $this->emitAsChecker($order);
        $payment = app(PaymentService::class)->execute($order->fresh(), ['amount' => 40_000_000], $this->user->id);

        $this->assertTrue(
            StatusHistory::query()->where('entity_type', 'Payment')->where('entity_id', $payment->id)->exists(),
            'Le paiement doit produire une entrée de status_history.'
        );
    }

    /** Lot 1 #6 — si la transition workflow échoue, la création de la liquidation est annulée (atomicité). */
    public function test_transition_failure_rolls_back_liquidation_creation(): void
    {
        $commitment = $this->approvedCommitment(50_000_000);

        // Workflow défaillant injecté APRÈS construction de l'engagement.
        $this->mock(WorkflowCoordinator::class, function ($m) {
            $m->shouldReceive('transition')->andThrow(new \RuntimeException('workflow indisponible'));
        });

        try {
            app(LiquidationService::class)->createFromCommitment($commitment->fresh(), ['gross_amount' => 50_000_000, 'reference' => 'LIQ-FAIL']);
            $this->fail('La création aurait dû échouer et être annulée.');
        } catch (\RuntimeException $e) {
            // attendu
        }

        $this->assertSame(0, Liquidation::query()->where('commitment_id', $commitment->id)->count());
    }

    /** Lot 2 #5 — annuler un engagement réservé libère la réservation et restaure le disponible. */
    public function test_cancel_reserved_commitment_releases_reservation_and_restores_available(): void
    {
        $ledger = app(BudgetLedgerService::class);
        $line = $this->budgetLine();
        $availBefore = $ledger->lineBalances($line->fresh())['available'];

        $commitment = $this->reservedCommitment(30_000_000);
        $availReserved = $ledger->lineBalances($line->fresh())['available'];
        $this->assertEqualsWithDelta($availBefore - 30_000_000, $availReserved, 0.01);

        app(CommitmentService::class)->cancel($commitment->fresh(), $this->user->id, 'annulation test');

        $this->assertSame('cancelled', $commitment->fresh()->status);
        $this->assertEqualsWithDelta($availBefore, $ledger->lineBalances($line->fresh())['available'], 0.01, 'Le crédit réservé doit être dégelé.');

        $lineId = $commitment->lines()->first()->id;
        $this->assertSame('closed', CreditReservation::query()->where('commitment_line_id', $lineId)->firstOrFail()->status);
    }

    /** Lot 2 #5 — après annulation, le besoin redevient engageable. */
    public function test_cancel_frees_need_for_re_engagement(): void
    {
        $need = $this->approvedNeed(20_000_000);
        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $cmt = app(CommitmentService::class);

        $c1 = $cmt->createFromNeed($need->fresh(), $tp->id, $this->user->id);
        $cmt->reserveAll($c1->fresh(), $this->user->id);
        $cmt->cancel($c1->fresh(), $this->user->id);

        $c2 = $cmt->createFromNeed($need->fresh(), $tp->id, $this->user->id);
        $this->assertNotSame($c1->id, $c2->id);
    }

    /** Lot 2 #5 — un engagement déjà visé ne peut pas être annulé (écriture au grand livre postée). */
    public function test_cannot_cancel_approved_commitment(): void
    {
        $commitment = $this->approvedCommitment(25_000_000);

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->cancel($commitment->fresh(), $this->user->id);
    }

    /** Lot 3 #7 — l'initiateur d'un engagement ne peut pas le viser lui-même. */
    public function test_maker_cannot_vise_own_commitment(): void
    {
        $commitment = $this->inControlCommitment(20_000_000); // créé et instruit par $this->user

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->approve($commitment->fresh(), $this->user->id); // même acteur → SoD
    }

    /** Lot 3 #7 — le créateur d'une liquidation ne peut pas la valider lui-même. */
    public function test_maker_cannot_validate_own_liquidation(): void
    {
        $commitment = $this->approvedCommitment(30_000_000);
        // createFromCommitment sous $this->user → liquidation.created_by = $this->user
        $liq = app(LiquidationService::class)->createFromCommitment($commitment, ['gross_amount' => 30_000_000, 'reference' => 'LIQ-SOD']);

        $this->expectException(ValidationException::class);
        app(LiquidationService::class)->validate($liq->fresh()); // toujours $this->user → SoD
    }

    /** Lot 3 #7 — le payeur ne peut pas être l'émetteur de l'ordonnancement. */
    public function test_emitter_cannot_execute_payment(): void
    {
        $commitment = $this->approvedCommitment(20_000_000);
        $liq = app(LiquidationService::class)->createFromCommitment($commitment, ['gross_amount' => 20_000_000, 'reference' => 'LIQ-EX']);
        $this->validateAsChecker($liq);
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->user->id);
        $this->emitAsChecker($order); // émis par $this->checker

        // Le même $checker tente de payer → séparation des fonctions.
        $this->expectException(ValidationException::class);
        $this->actingAs($this->checker);
        app(PaymentService::class)->execute($order->fresh(), ['amount' => 20_000_000], $this->checker->id);
    }

    /** Lot 4 M4 — les taxes/retenues diminuent le net ; le net ne dépasse jamais le brut. */
    public function test_liquidation_taxes_reduce_net(): void
    {
        $commitment = $this->approvedCommitment(100_000_000);
        $liq = app(LiquidationService::class)->createFromCommitment($commitment, [
            'gross_amount' => 100_000_000,
            'taxes_amount' => 10_000_000,
            'reference' => 'LIQ-TVA',
        ]);

        $this->assertEqualsWithDelta(90_000_000, (float) $liq->net_amount, 0.01);
        $this->assertLessThanOrEqual((float) $liq->gross_amount, (float) $liq->net_amount);
    }

    /** Lot 4 M2 — un besoin dont la devise diffère de la ligne budgétaire est refusé à l'engagement. */
    public function test_currency_mismatch_rejected(): void
    {
        $eur = Currency::query()->where('code', 'EUR')->firstOrFail();
        $line = $this->budgetLine(); // devise XAF
        $org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-CUR-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Devise incohérente',
            'need_type' => 'services',
            'currency_id' => $eur->id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => 1_000_000, 'estimated_amount' => 1_000_000]],
        ], $this->user->id);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->checker);
        app(NeedService::class)->approve($need->fresh(), $this->checker->id);
        $this->actingAs($this->user);
        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();

        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->createFromNeed($need->fresh(), $tp->id, $this->user->id);
    }

    /** Lot 4 M3 — un dépassement de crédit est rendu visible (overrun) au lieu d'être masqué. */
    public function test_over_commitment_surfaces_overrun(): void
    {
        $ledger = app(BudgetLedgerService::class);
        $line = $this->budgetLine();
        $revised = (float) $ledger->lineBalances($line->fresh())['revised'];

        // Poste une écriture d'engagement supérieure au révisé (hors gardes) → dépassement.
        $ledger->postEngagementEntry($line->fresh(), $revised + 1_000_000, 'ENG-OVR', Commitment::class, (string) Str::uuid());

        $b = $ledger->lineBalances($line->fresh());
        $this->assertSame(0.0, (float) $b['available'], 'Le disponible reste planché à 0.');
        $this->assertGreaterThan(0, $b['overrun'], 'Le dépassement doit être exposé.');
        $this->assertTrue($b['is_overrun']);
    }

    /** Lot 5 F1 — une référence n'est pas réutilisée après suppression logique (soft-delete). */
    public function test_reference_not_reused_after_soft_delete(): void
    {
        $svc = app(CommitmentService::class);
        $commitment = $this->reservedCommitment(10_000_000);
        $ref = $commitment->reference;

        $commitment->delete(); // suppression logique : la référence reste dans l'index unique

        $next = $svc->generateReference((int) $this->exercise->fiscal_year);
        $this->assertNotSame($ref, $next, 'La référence ne doit pas être réutilisée après soft-delete.');
    }

    /** Lot 5 F2 — la répartition du paiement entre lignes ne dérive pas (Σ parts = montant exact). */
    public function test_payment_split_has_no_rounding_drift(): void
    {
        $line = $this->budgetLine();
        $org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();

        // Besoin à 3 lignes dont les montants ne se répartissent pas rondement (total 100 000 000).
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-F2-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $line->id,
            'subject' => 'F2 arrondi',
            'need_type' => 'services',
            'currency_id' => $line->currency_id,
            'lines' => [
                ['item_type' => 'services', 'description' => 'a', 'quantity' => 1, 'unit_price' => 33_333_333, 'estimated_amount' => 33_333_333],
                ['item_type' => 'services', 'description' => 'b', 'quantity' => 1, 'unit_price' => 33_333_333, 'estimated_amount' => 33_333_333],
                ['item_type' => 'services', 'description' => 'c', 'quantity' => 1, 'unit_price' => 33_333_334, 'estimated_amount' => 33_333_334],
            ],
        ], $this->user->id);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->checker);
        app(NeedService::class)->approve($need->fresh(), $this->checker->id);
        $this->actingAs($this->user);

        $commitment = $this->approveCommitmentFromNeed($need->fresh(), 100_000_000);
        $liq = app(LiquidationService::class)->createFromCommitment($commitment, ['gross_amount' => 100_000_000, 'reference' => 'LIQ-F2']);
        $this->validateAsChecker($liq);
        $order = app(PaymentOrderService::class)->createFromLiquidation($liq->fresh(), $this->user->id);
        $this->emitAsChecker($order);
        $payment = app(PaymentService::class)->execute($order->fresh(), ['amount' => 100_000_000], $this->user->id);

        $posted = (float) BudgetLedgerEntry::query()
            ->where('source_type', Payment::class)
            ->where('source_id', $payment->id)
            ->where('entry_type', 'payment')
            ->sum('debit');

        $this->assertEqualsWithDelta(100_000_000, $posted, 0.0001, 'La somme des parts postées doit égaler exactement le montant payé.');
    }

    // --- Helpers de construction de la chaîne -------------------------------

    /** Instruit + vise un engagement issu d'un besoin déjà approuvé (visa par le contrôleur). */
    private function approveCommitmentFromNeed(Need $need, float $amount): Commitment
    {
        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $cmt = app(CommitmentService::class);

        $commitment = $cmt->createFromNeed($need, $tp->id, $this->user->id);
        $cmt->reserveAll($commitment->fresh(), $this->user->id);

        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id,
            'third_party_id' => $tp->id,
            'reference' => 'CTR-ITG-'.$this->seq,
            'title' => 'Contrat test intégrité',
            'amount' => $amount,
            'start_date' => now()->toDateString(),
            'created_by' => $this->user->id,
            'status' => 'active',
        ]);

        $cmt->recordLegal($commitment->fresh(), $contract->id, $this->user->id);
        $cmt->recordAccounting($commitment->fresh(), $this->user->id);

        $this->actingAs($this->checker);
        $cmt->approve($commitment->fresh(), $this->checker->id);
        $this->actingAs($this->user);

        return $commitment->fresh();
    }

    private function validateAsChecker(Liquidation $liq): Liquidation
    {
        $this->actingAs($this->checker);
        $r = app(LiquidationService::class)->validate($liq->fresh());
        $this->actingAs($this->user);

        return $r;
    }

    private function emitAsChecker(PaymentOrder $order): PaymentOrder
    {
        $this->actingAs($this->checker);
        $r = app(PaymentOrderService::class)->emit($order->fresh(), $this->checker->id);
        $this->actingAs($this->user);

        return $r;
    }

    private function budgetLine(): BudgetLine
    {
        $versionId = Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id;

        return BudgetLine::query()->where('budget_version_id', $versionId)->where('code', '66101')->firstOrFail();
    }

    private function approvedNeed(float $amount): Need
    {
        $line = $this->budgetLine();
        $org = OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-ITG-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Test intégrité',
            'need_type' => 'services',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'Prestation', 'quantity' => 1, 'unit_price' => $amount, 'estimated_amount' => $amount]],
        ], $this->user->id);

        app(NeedService::class)->submit($need->fresh());
        // Séparation des fonctions : le demandeur ($this->user) ne valide pas son propre besoin.
        $this->actingAs($this->checker);
        app(NeedService::class)->approve($need->fresh(), $this->checker->id);
        $this->actingAs($this->user);

        return $need->fresh();
    }

    private function reservedCommitment(float $amount): Commitment
    {
        $need = $this->approvedNeed($amount);
        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $cmt = app(CommitmentService::class);

        $commitment = $cmt->createFromNeed($need, $tp->id, $this->user->id);
        $cmt->reserveAll($commitment->fresh(), $this->user->id);

        return $commitment->fresh();
    }

    /** Engagement instruit jusqu'à l'étape comptable (statut in_control), créé par $this->user, non visé. */
    private function inControlCommitment(float $amount): Commitment
    {
        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();
        $cmt = app(CommitmentService::class);
        $commitment = $this->reservedCommitment($amount);

        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id,
            'third_party_id' => $tp->id,
            'reference' => 'CTR-ITG-'.$this->seq,
            'title' => 'Contrat test intégrité',
            'amount' => $amount,
            'start_date' => now()->toDateString(),
            'created_by' => $this->user->id,
            'status' => 'active',
        ]);

        $cmt->recordLegal($commitment->fresh(), $contract->id, $this->user->id);
        $cmt->recordAccounting($commitment->fresh(), $this->user->id);

        return $commitment->fresh();
    }

    private function approvedCommitment(float $amount): Commitment
    {
        $commitment = $this->inControlCommitment($amount);

        // Visa par un acteur DISTINCT du créateur (séparation des fonctions).
        $this->actingAs($this->checker);
        app(CommitmentService::class)->approve($commitment->fresh(), $this->checker->id);
        $this->actingAs($this->user);

        return $commitment->fresh();
    }
}
