<?php

namespace Tests\Feature;

use App\Livewire\Besoins\Impact;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\NeedModification;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedReductionService;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\NeedSupplementService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Modification des besoins — Lot 6 : expression complémentaire liée et réduction bornée au non-engagé.
 */
class NeedSupplementReductionTest extends TestCase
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

    private function approvedNeed(float $unitPrice = 1000): Need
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
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 1, 'unit_price' => $unitPrice]],
        ], $this->requester->id);
        $service->submit($need);
        $service->approve($need->refresh(), $this->admin->id);

        return $need->refresh();
    }

    /** La réduction abaisse le montant validé et conserve le montant de référence. */
    public function test_reduction_lowers_amount(): void
    {
        $need = $this->approvedNeed(1000);
        app(NeedReductionService::class)->reduce($need, $this->admin->id, 400, 'Ajustement à la baisse');

        $need->refresh();
        $this->assertSame(400.0, (float) $need->estimated_amount);
        $this->assertSame(1000.0, (float) $need->original_amount);

        $mod = NeedModification::query()->where('need_id', $need->id)->where('type', 'reduction')->firstOrFail();
        $this->assertSame(1000.0, (float) $mod->amount_before);
        $this->assertSame(400.0, (float) $mod->amount_after);
    }

    /** La réduction ne peut pas dépasser le montant validé. */
    public function test_reduction_cannot_exceed_current(): void
    {
        $need = $this->approvedNeed(1000);
        $this->expectException(ValidationException::class);
        app(NeedReductionService::class)->reduce($need, $this->admin->id, 1200, 'Trop haut');
    }

    /** La réduction ne peut pas descendre sous le montant déjà engagé. */
    public function test_reduction_cannot_go_below_committed(): void
    {
        $need = Need::query()->has('commitments')->firstOrFail();
        $committed = app(CommitmentService::class)->committedAmount($need);

        if ($committed <= 0) {
            $this->markTestSkipped('Le jeu de test ne comporte pas de besoin engagé.');
        }

        $this->expectException(ValidationException::class);
        app(NeedReductionService::class)->reduce($need, $this->admin->id, $committed - 1, 'Sous l\'engagé');
    }

    /** Le complément crée une nouvelle expression liée sans modifier l'initiale. */
    public function test_supplement_creates_linked_need(): void
    {
        $need = $this->approvedNeed(1000);
        $supplement = app(NeedSupplementService::class)->createSupplement($need, $this->requester->id, [
            'reason' => 'Quantité additionnelle',
            'lines' => [['item_type' => 'goods', 'description' => 'Complément', 'quantity' => 2, 'unit_price' => 500]],
        ]);

        $this->assertSame($need->id, $supplement->parent_need_id);
        $this->assertSame(1000.0, (float) $supplement->estimated_amount);
        $this->assertSame('draft', $supplement->status);
        // Le besoin initial n'est pas modifié.
        $this->assertSame(1000.0, (float) $need->fresh()->estimated_amount);

        $mod = NeedModification::query()->where('need_id', $need->id)->where('type', 'supplement')->firstOrFail();
        $this->assertSame(2000.0, (float) $mod->amount_after);
    }

    /** L'écran d'impact permet de réduire. */
    public function test_impact_screen_reduce(): void
    {
        $need = $this->approvedNeed(1000);

        Livewire::actingAs($this->admin)
            ->test(Impact::class, ['need' => $need])
            ->set('reduceAmount', '300')
            ->set('reduceReason', 'Réduction via écran')
            ->call('reduce')
            ->assertHasNoErrors();

        $this->assertSame(300.0, (float) $need->fresh()->estimated_amount);
    }
}
