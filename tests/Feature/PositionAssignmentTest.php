<?php

namespace Tests\Feature;

use App\Enums\UserAssignmentStatus;
use App\Models\CostCenter;
use App\Models\Position;
use App\Models\PositionType;
use App\Models\User;
use App\Models\UserAssignment;
use App\Services\Security\PositionAssignmentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Rôles/habilitations CEEAC — Lot 2 : postes enrichis, types de poste, centres de coût, et affectations
 * personne↔poste↔structure avec rôle applicatif et unicité du titulaire principal (ORG-006/007).
 */
class PositionAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function user(): User
    {
        return User::query()->create([
            'username' => 'u-'.uniqid(), 'email' => uniqid().'@ceeac.int',
            'display_name' => 'Test', 'password' => Hash::make('x'), 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }

    /** Types de poste, centres de coût et postes CEEAC enrichis sont seedés. */
    public function test_reference_data_seeded(): void
    {
        $this->assertGreaterThanOrEqual(10, PositionType::query()->count());
        $this->assertGreaterThanOrEqual(10, CostCenter::query()->count());

        $agentComptable = Position::query()->where('code', 'PST-AGENT-COMPTABLE')->firstOrFail();
        $this->assertSame('agent-comptable', $agentComptable->default_role_code);
        $this->assertSame('accounting', $agentComptable->category);
        $this->assertNotNull($agentComptable->positionType);

        // Centre de coût rattaché à sa structure.
        $cc = CostCenter::query()->where('code', 'CC-DPRES-ACC')->firstOrFail();
        $this->assertNotNull($cc->organizationUnit);
    }

    /** L'affectation relie la personne au poste + structure et attribue le rôle applicatif par défaut. */
    public function test_assign_position_grants_role(): void
    {
        $user = $this->user();

        $assignment = app(PositionAssignmentService::class)->assign($user, 'PST-EXPERT-BUDGET', 'DSG-DPPB-SB');

        $this->assertSame(UserAssignmentStatus::Active, $assignment->status);
        $this->assertNotNull($assignment->position);
        $this->assertSame('DSG-DPPB-SB', $assignment->organizationUnit->code);
        $this->assertTrue($user->fresh()->hasRole('expert-budget'));
    }

    /** ORG-006 : un nouveau titulaire principal clôture l'ancien (historique conservé). */
    public function test_single_active_primary_titulaire(): void
    {
        $service = app(PositionAssignmentService::class);
        $userA = $this->user();
        $userB = $this->user();

        $a = $service->assign($userA, 'PST-DIRECTEUR', 'DSG-DPPB', ['start_date' => '2026-01-01']);
        $service->assign($userB, 'PST-DIRECTEUR', 'DSG-DPPB', ['start_date' => '2026-06-01']);

        // L'affectation de A est clôturée (jamais supprimée), celle de B active.
        $this->assertSame(UserAssignmentStatus::Ended, $a->fresh()->status);
        $this->assertSame(1, UserAssignment::query()
            ->where('position_id', $a->position_id)
            ->where('organization_unit_id', $a->organization_unit_id)
            ->where('is_primary', true)->where('status', 'active')->count());
    }
}
