<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot 7 « État de Besoins » — Fiche PDF (génération, périmètre, permission).
 */
class NeedSheetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Exercise $exercise;

    private OrganizationUnit $orgA;

    private OrganizationUnit $orgB;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->exercise = Exercise::current();

        $units = OrganizationUnit::query()
            ->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))
            ->orderBy('code')->take(2)->get();
        $this->orgA = $units[0];
        $this->orgB = $units[1];
    }

    private function needIn(OrganizationUnit $org): Need
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();

        return app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-PDF-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Fiche PDF',
            'need_type' => 'goods',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 2, 'unit_price' => 15000, 'estimated_amount' => 0]],
        ], $this->admin->id);
    }

    private function scopedUser(OrganizationUnit $org): User
    {
        $u = User::query()->create([
            'username' => 'pdf.agent.'.(++$this->seq),
            'email' => 'pdf.agent.'.$this->seq.'@ceeac.int',
            'display_name' => 'Agent PDF',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $u->assignRole('initiateur');
        $u->assignments()->create([
            'organization_unit_id' => $org->id,
            'start_date' => now()->toDateString(),
            'is_primary' => true,
            'status' => 'active',
        ]);

        return $u;
    }

    /** La fiche PDF est générée pour un besoin du périmètre. */
    public function test_pdf_is_generated(): void
    {
        $need = $this->needIn($this->orgA);

        $response = $this->actingAs($this->admin)->get(route('depense.besoins.pdf', $need));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    /** Un besoin hors périmètre n'est pas imprimable (anti-IDOR). */
    public function test_pdf_out_of_scope_is_forbidden(): void
    {
        $need = $this->needIn($this->orgB);
        $agentA = $this->scopedUser($this->orgA);

        $this->actingAs($agentA)->get(route('depense.besoins.pdf', $need))->assertNotFound();
    }

    /** Sans la permission needs.view, la fiche PDF est refusée. */
    public function test_pdf_requires_permission(): void
    {
        $need = $this->needIn($this->orgA);

        $comptable = User::query()->create([
            'username' => 'comptable.pdf',
            'email' => 'comptable.pdf@ceeac.int',
            'display_name' => 'Comptable',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $comptable->assignRole('comptable');

        $this->actingAs($comptable)->get(route('depense.besoins.pdf', $need))->assertForbidden();
    }
}
