<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\NeedVersion;
use App\Models\User;
use App\Notifications\NeedDecisionNotification;
use App\Reports\ReportRegistry;
use App\Services\Expenditure\NeedCorrectionService;
use App\Services\Expenditure\NeedService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Modification des besoins — Lot 9 : reprise V1 des besoins existants, rapport des modifications,
 * notification d'échéance de correction.
 */
class NeedModificationLot9Test extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->requester = User::query()->where('username', 'initiateur')->firstOrFail();
        $this->validator = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    private function submittedNeed(): Need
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
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 1, 'unit_price' => 1000]],
        ], $this->requester->id);

        return $service->submit($need);
    }

    /** La reprise crée la version V1 des besoins existants, de façon idempotente. */
    public function test_initialize_versions(): void
    {
        $need = Need::query()->firstOrFail();
        $this->assertSame(0, $need->versions()->count());

        Artisan::call('needs:initialize-versions');
        $this->assertSame(1, $need->fresh()->versions()->count());
        $this->assertSame(1, NeedVersion::query()->where('need_id', $need->id)->where('version_no', 1)->count());

        // Idempotent : un second passage ne recrée pas de version.
        Artisan::call('needs:initialize-versions');
        $this->assertSame(1, $need->fresh()->versions()->count());
    }

    /** Le rapport RPT-EB-MOD-01 est enregistré et consolide les modifications. */
    public function test_modifications_report(): void
    {
        $registry = app(ReportRegistry::class);
        $this->assertTrue($registry->all()->contains(fn ($r) => $r->code() === 'RPT-EB-MOD-01'));

        $need = $this->submittedNeed();
        app(NeedCorrectionService::class)->returnForCorrection($need, $this->validator->id, ['reason' => 'Corriger', 'fields' => ['subject']]);

        $data = $registry->get('RPT-EB-MOD-01')->generate(Exercise::current());
        $this->assertSame('TOTAL', end($data['rows'])[0]);
        $this->assertGreaterThanOrEqual(1, end($data['rows'])[1]);
    }

    /** La commande notifie les demandeurs des corrections en retard. */
    public function test_notify_correction_due(): void
    {
        $need = $this->submittedNeed();
        app(NeedCorrectionService::class)->returnForCorrection($need, $this->validator->id, [
            'reason' => 'À corriger', 'fields' => ['subject'], 'due_date' => now()->subDay()->toDateString(),
        ]);

        Notification::fake();
        Artisan::call('needs:notify-correction-due');

        Notification::assertSentTo($this->requester, NeedDecisionNotification::class);
    }
}
