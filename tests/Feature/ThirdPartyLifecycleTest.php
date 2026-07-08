<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Exercise;
use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\ThirdPartyDecisionNotification;
use App\Services\ThirdParty\ThirdPartyQualificationService;
use App\Services\ThirdParty\ThirdPartyService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 2 « Tiers » — CRUD + workflow de qualification (brouillon → vérifié → qualifié → validé) + SoD.
 */
class ThirdPartyLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private Exercise $exercise;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->exercise = Exercise::current();
        $this->actingAs($this->manager);
    }

    private function draftSupplier(array $overrides = []): ThirdParty
    {
        return app(ThirdPartyService::class)->create(array_merge([
            'type' => 'supplier', 'legal_name' => 'Fournisseur SARL', 'email' => 'contact@fourn.ga',
        ], $overrides), $this->manager->id);
    }

    /** La création génère un code et positionne le tiers en brouillon. */
    public function test_create_generates_code_and_draft(): void
    {
        $tp = $this->draftSupplier();
        $this->assertNotEmpty($tp->code);
        $this->assertSame('draft', $tp->status);
        $this->assertSame($this->manager->id, $tp->created_by);
    }

    /** Un code tiers en doublon est refusé. */
    public function test_duplicate_code_refused(): void
    {
        $this->draftSupplier(['code' => 'TP-DUP']);
        $this->expectException(ValidationException::class);
        $this->draftSupplier(['code' => 'TP-DUP']);
    }

    /** Circuit complet de qualification : brouillon → soumis → qualifié → validé. */
    public function test_qualification_workflow(): void
    {
        $qual = app(ThirdPartyQualificationService::class);
        $tp = $this->draftSupplier();

        $qual->submit($tp->fresh(), $this->manager->id);
        $this->assertSame('in_verification', $tp->fresh()->status);

        $qual->qualify($tp->fresh(), $this->controller->id);
        $this->assertSame('qualified', $tp->fresh()->status);

        $qual->validate($tp->fresh(), $this->controller->id);
        $this->assertSame('validated', $tp->fresh()->status);
        $this->assertSame($this->controller->id, $tp->fresh()->validated_by);
        $this->assertTrue($tp->fresh()->isEligible());
    }

    /** SoD : le qualificateur ne peut pas être l'auteur du tiers. */
    public function test_qualify_requires_distinct_actor(): void
    {
        $qual = app(ThirdPartyQualificationService::class);
        $tp = $this->draftSupplier();
        $qual->submit($tp->fresh(), $this->manager->id);

        $this->expectException(ValidationException::class);
        $qual->qualify($tp->fresh(), $this->manager->id);
    }

    /** La qualification exige une coordonnée de contact. */
    public function test_qualify_requires_contact(): void
    {
        $qual = app(ThirdPartyQualificationService::class);
        $tp = $this->draftSupplier(['email' => null]); // aucune coordonnée
        $qual->submit($tp->fresh(), $this->manager->id);

        $this->expectException(ValidationException::class);
        $qual->qualify($tp->fresh(), $this->controller->id);
    }

    /** La validation notifie l'auteur (multicanal). */
    public function test_validate_notifies_author(): void
    {
        $qual = app(ThirdPartyQualificationService::class);
        $tp = $this->draftSupplier();
        $qual->submit($tp->fresh(), $this->manager->id);
        $qual->qualify($tp->fresh(), $this->controller->id);

        Notification::fake();
        $qual->validate($tp->fresh(), $this->controller->id);

        Notification::assertSentTo($this->manager, ThirdPartyDecisionNotification::class);
    }

    /** Blocage motivé rend le tiers non éligible ; la restauration le réactive. */
    public function test_block_then_restore(): void
    {
        $svc = app(ThirdPartyService::class);
        $tp = $this->draftSupplier(['status' => 'active']);

        try {
            $svc->block($tp->fresh(), $this->controller->id, '');
            $this->fail('Le blocage sans motif aurait dû être refusé.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $svc->block($tp->fresh(), $this->controller->id, 'Litige en cours');
        $this->assertSame('blocked', $tp->fresh()->status);
        $this->assertFalse($tp->fresh()->isEligible());

        $svc->restore($tp->fresh(), $this->controller->id, 'Litige résolu');
        $this->assertSame('active', $tp->fresh()->status);
        $this->assertTrue($tp->fresh()->isEligible());
    }

    /** Un tiers utilisé dans une opération ne peut pas être supprimé ; un tiers inutilisé, oui. */
    public function test_used_third_party_cannot_be_deleted(): void
    {
        $svc = app(ThirdPartyService::class);
        $used = $this->draftSupplier();
        Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $used->id, 'reference' => 'CTR-TP-1',
            'title' => 'Contrat', 'amount' => 1_000_000, 'start_date' => now()->toDateString(),
            'created_by' => $this->manager->id, 'status' => 'active',
        ]);

        $this->assertTrue($svc->isUsed($used->fresh()));
        try {
            $svc->delete($used->fresh());
            $this->fail('La suppression d\'un tiers utilisé aurait dû être refusée.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('delete', $e->errors());
        }

        $unused = $this->draftSupplier();
        $svc->delete($unused->fresh());
        $this->assertSoftDeleted('third_parties', ['id' => $unused->id]);
    }

    /** assertEligible bloque un tiers non éligible. */
    public function test_assert_eligible_blocks_non_eligible(): void
    {
        $svc = app(ThirdPartyService::class);
        $tp = $this->draftSupplier(['status' => 'draft']);

        $this->expectException(ValidationException::class);
        $svc->assertEligible($tp);
    }
}
