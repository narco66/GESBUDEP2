<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Contract;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 6 « Engagement » — Types d'engagement & pièces justificatives conditionnelles (GED).
 */
class CommitmentDocumentsTest extends TestCase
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

    private function draftCommitment(): Commitment
    {
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $this->exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();

        $need = app(NeedService::class)->create([
            'exercise_id' => $this->exercise->id,
            'reference' => 'EB-P6-'.(++$this->seq),
            'organization_unit_id' => $this->org->id,
            'budget_line_id' => $line->id,
            'subject' => 'Besoin', 'need_type' => 'services', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'services', 'description' => 'x', 'quantity' => 1, 'unit_price' => 12_000_000, 'estimated_amount' => 12_000_000]],
        ], $this->manager->id);
        app(NeedService::class)->submit($need->fresh());
        $this->actingAs($this->controller);
        app(NeedService::class)->approve($need->fresh(), $this->controller->id);
        $this->actingAs($this->manager);

        $tp = ThirdParty::query()->where('code', 'FOUR-002')->firstOrFail();

        return app(CommitmentService::class)->createFromNeed($need->fresh(), $tp->id, $this->manager->id);
    }

    private function prepare(Commitment $c): Commitment
    {
        $s = app(CommitmentService::class);
        $s->reserveAll($c->fresh(), $this->manager->id);
        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $c->third_party_id,
            'reference' => 'CTR-P6-'.$this->seq, 'title' => 'Contrat', 'amount' => $c->total_amount,
            'start_date' => now()->toDateString(), 'created_by' => $this->manager->id, 'status' => 'active',
        ]);
        $s->recordLegal($c->fresh(), $contract->id, $this->manager->id);
        $s->recordAccounting($c->fresh(), $this->manager->id);

        return $c->fresh();
    }

    private function attach(Commitment $c, string $code): void
    {
        $type = DocumentType::query()->where('code', $code)->firstOrFail();
        $doc = Document::query()->create([
            'exercise_id' => $c->exercise_id, 'document_type_id' => $type->id,
            'title' => $code, 'classification' => 'internal', 'current_version_no' => 1, 'status' => 'active',
        ]);
        DocumentLink::query()->create([
            'document_id' => $doc->id, 'entity_type' => 'Commitment', 'entity_id' => $c->id, 'relation_type' => 'attachment',
        ]);
    }

    /** Chaque type d'engagement impose ses pièces obligatoires. */
    public function test_required_documents_depend_on_type(): void
    {
        $c = $this->draftCommitment();
        $c->update(['engagement_type' => 'bon_commande']);
        $service = app(CommitmentService::class);

        $required = $service->requiredDocumentTypes($c->fresh())->pluck('code')->sort()->values()->all();
        $this->assertSame(['BC', 'DEVIS'], $required);
        // Aucune pièce jointe → toutes manquantes.
        $this->assertCount(2, $service->missingRequiredDocuments($c->fresh()));
    }

    /** Sans type d'engagement, aucune pièce n'est imposée (rétro-compatible). */
    public function test_no_type_means_no_required_documents(): void
    {
        $c = $this->draftCommitment();
        $this->assertTrue(app(CommitmentService::class)->requiredDocumentTypes($c)->isEmpty());
        $this->assertTrue(app(CommitmentService::class)->missingRequiredDocuments($c)->isEmpty());
    }

    /** Le visa est bloqué tant que les pièces obligatoires du type ne sont pas jointes. */
    public function test_visa_blocked_when_mandatory_pieces_missing(): void
    {
        $c = $this->draftCommitment();
        $c->update(['engagement_type' => 'bon_commande']);
        $c = $this->prepare($c);

        $this->actingAs($this->controller);
        $this->expectException(ValidationException::class);
        app(CommitmentService::class)->approve($c->fresh(), $this->controller->id);
    }

    /** Le visa passe une fois toutes les pièces obligatoires jointes. */
    public function test_visa_allowed_when_pieces_provided(): void
    {
        $c = $this->draftCommitment();
        $c->update(['engagement_type' => 'bon_commande']);
        $c = $this->prepare($c);
        $this->attach($c, 'DEVIS');
        $this->attach($c, 'BC');

        $this->assertTrue(app(CommitmentService::class)->missingRequiredDocuments($c->fresh())->isEmpty());

        $approved = app(CommitmentService::class)->approve($c->fresh(), $this->controller->id);
        $this->assertSame('approved', $approved->status);
    }
}
