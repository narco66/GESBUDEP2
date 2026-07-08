<?php

namespace Tests\Feature;

use App\Livewire\Engagements\Index;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 7 « Engagement » — Écrans : liste filtrable (type d'engagement & nature).
 */
class CommitmentListTest extends TestCase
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

    private function supplier(): string
    {
        return ThirdParty::query()->where('code', 'FOUR-002')->value('id');
    }

    private function approvedNeed(float $amount): Need
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-P7-'.(++$this->seq),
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

    /** La liste se filtre par type d'engagement et par nature (initial/partiel). */
    public function test_list_filters_by_type_and_kind(): void
    {
        $s = app(CommitmentService::class);

        $a = $s->createFromNeed($this->approvedNeed(20_000_000), $this->supplier(), $this->manager->id); // initial
        $a->update(['engagement_type' => 'marche']);

        $b = $s->createFromNeed($this->approvedNeed(20_000_000), $this->supplier(), $this->manager->id, 8_000_000); // partiel
        $b->update(['engagement_type' => 'bon_commande']);

        Livewire::test(Index::class)
            ->assertSee($a->reference)
            ->assertSee($b->reference)
            // Filtre par type d'engagement.
            ->set('typeFilter', 'marche')
            ->assertSee($a->reference)
            ->assertDontSee($b->reference)
            // Filtre par nature.
            ->set('typeFilter', '')
            ->set('kindFilter', 'partial')
            ->assertSee($b->reference)
            ->assertDontSee($a->reference)
            // Réinitialisation.
            ->call('resetFilters')
            ->assertSee($a->reference)
            ->assertSee($b->reference);
    }

    /** Le filtre par nature « complémentaire » n'affiche que les engagements complémentaires. */
    public function test_list_filters_complement(): void
    {
        $s = app(CommitmentService::class);
        $need = $this->approvedNeed(20_000_000);
        $initial = $s->createFromNeed($need->fresh(), $this->supplier(), $this->manager->id, 8_000_000);
        $complement = $s->createComplement($initial->fresh(), $this->manager->id);

        Livewire::test(Index::class)
            ->set('kindFilter', 'complement')
            ->assertSee($complement->reference)
            ->assertDontSee($initial->reference);
    }
}
