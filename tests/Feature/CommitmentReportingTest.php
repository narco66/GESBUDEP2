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
use App\Notifications\ReservationExpiryNotification;
use App\Reports\EngagementsConsolidationReport;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Lot 9 « Engagement » — États récapitulatifs (reporting) & notifications (échéance des réservations).
 */
class CommitmentReportingTest extends TestCase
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

    private function prepared(float $amount): Commitment
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-P9-'.(++$this->seq),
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
        $s = app(CommitmentService::class);
        $c = $s->createFromNeed($need->fresh(), $tp->id, $this->manager->id);
        $s->reserveAll($c->fresh(), $this->manager->id);
        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $c->third_party_id,
            'reference' => 'CTR-P9-'.$this->seq, 'title' => 'Contrat', 'amount' => $c->total_amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $s->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $s->recordAccounting($c->fresh(), $this->manager->id);

        return $c->fresh();
    }

    private function approved(float $amount): Commitment
    {
        return app(CommitmentService::class)->approve($this->prepared($amount)->fresh(), $this->controller->id);
    }

    /** La consolidation agrège l'engagé net, la part visée, l'en-cours et les dégagements. */
    public function test_consolidation_report_aggregates(): void
    {
        // Base de référence : le socle seedé peut déjà comporter des engagements. On mesure l'écart.
        $report = app(EngagementsConsolidationReport::class);
        $totalRow = fn (array $r): array => collect($r['rows'])->firstWhere(0, 'TOTAL');
        $before = $totalRow($report->generate($this->exercise));

        $this->approved(20_000_000);                       // visé, net 20 M
        $reduced = $this->approved(10_000_000);            // visé puis réduit à 6 M (dégagé 4 M)
        app(CommitmentService::class)->reduce($reduced->fresh(), 6_000_000, $this->controller->id, 'Révision');
        $this->prepared(15_000_000);                       // en cours (in_control)

        $out = $report->generate($this->exercise);
        $this->assertSame(['Structure', 'Nombre', 'Engagé net', 'Visé', 'En cours', 'Dégagements'], $out['headers']);
        $after = $totalRow($out);

        $this->assertSame(3, $after[1] - $before[1]);                       // +3 engagements
        $this->assertEqualsWithDelta(41_000_000, $after[2] - $before[2], 0.01); // net = 20 + 6 + 15
        $this->assertEqualsWithDelta(26_000_000, $after[3] - $before[3], 0.01); // visé = 20 + 6
        $this->assertEqualsWithDelta(15_000_000, $after[4] - $before[4], 0.01); // en cours = 15
        $this->assertEqualsWithDelta(4_000_000, $after[5] - $before[5], 0.01);  // dégagé = 4
    }

    /** Le command alerte le gestionnaire des réservations arrivant à échéance sur un engagement non visé. */
    public function test_expiring_reservation_notifies_manager(): void
    {
        Notification::fake();

        $soon = $this->prepared(12_000_000); // in_control, réservation active
        $soon->lines->first()->creditReservation->update(['expires_at' => now()->addDays(3)->toDateString()]);

        // Engagement non concerné : échéance lointaine (hors fenêtre 7 j).
        $far = $this->prepared(8_000_000);
        $far->lines->first()->creditReservation->update(['expires_at' => now()->addDays(60)->toDateString()]);

        $this->artisan('engagements:notify-expiring-reservations', ['--days' => 7])->assertSuccessful();

        Notification::assertSentTo($this->manager, ReservationExpiryNotification::class,
            fn ($n) => $n->reference === $soon->reference);
        Notification::assertSentTo($this->manager, ReservationExpiryNotification::class); // au moins celui-ci
        Notification::assertSentTimes(ReservationExpiryNotification::class, 1); // pas l'échéance lointaine
    }
}
