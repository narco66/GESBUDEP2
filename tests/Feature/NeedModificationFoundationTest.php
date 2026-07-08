<?php

namespace Tests\Feature;

use App\Enums\NeedStatus;
use App\Models\Need;
use App\Models\NeedModification;
use App\Models\NeedVersion;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Modification des Expressions de besoins — Lot 1 (fondations) : permissions fines, policy, immuabilité
 * post-validation, verrou optimiste, snapshots de version immuables, journal de modifications, enum.
 */
class NeedModificationFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function need(string $status = 'draft'): Need
    {
        $template = Need::query()->firstOrFail();
        $need = $template->replicate();
        $need->reference = 'EB-MODT-'.uniqid();
        $need->status = $status;
        $need->version = 1;
        $need->save();

        return $need;
    }

    /** Les enums exposent les garde-fous d'éditabilité. */
    public function test_status_enum_guards(): void
    {
        $this->assertTrue(NeedStatus::Draft->isEditable());
        $this->assertTrue(NeedStatus::Returned->isEditable());
        $this->assertFalse(NeedStatus::Approved->isEditable());
        $this->assertTrue(NeedStatus::Approved->isImmutable());
        $this->assertTrue(NeedStatus::Approved->canRevise());
        $this->assertFalse(NeedStatus::Draft->isImmutable());
    }

    /** Les permissions fines sont créées et affectées aux bons rôles. */
    public function test_permissions_seeded_and_assigned(): void
    {
        $initiateur = User::query()->where('username', 'initiateur')->firstOrFail();
        $this->assertTrue($initiateur->can('needs.correct-returned'));
        $this->assertTrue($initiateur->can('needs.request-revision'));
        $this->assertFalse($initiateur->can('needs.authorize-revision'));

        $cf = User::query()->where('username', 'controleur.financier')->firstOrFail();
        $this->assertTrue($cf->can('needs.return-for-correction'));
        $this->assertTrue($cf->can('needs.authorize-revision'));
        $this->assertTrue($cf->can('needs.reduce'));
    }

    /** Une expression validée est immuable sur ses champs métier ; le statut reste modifiable. */
    public function test_validated_need_business_fields_immutable(): void
    {
        $need = $this->need('draft');
        $need->update(['status' => 'approved']); // transition autorisée (statut non métier)
        $need->refresh();

        // Champ métier sur un besoin validé → interdit.
        try {
            $need->update(['subject' => 'Tentative de modification directe']);
            $this->fail('La modification directe d\'un besoin validé aurait dû être bloquée.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('immuable', $e->getMessage());
        }

        // Via la couche de révision, la modification est autorisée.
        Need::allowingModification(fn () => $need->update(['subject' => 'Révisé']));
        $this->assertSame('Révisé', $need->fresh()->subject);
    }

    /** Le verrou optimiste incrémente la version à chaque modification métier. */
    public function test_optimistic_version_increment_and_stale_guard(): void
    {
        $need = $this->need('draft');
        $this->assertSame(1, $need->version);

        $need->update(['subject' => 'Nouvel objet']);
        $this->assertSame(2, $need->fresh()->version);

        $this->expectException(\RuntimeException::class);
        $need->fresh()->assertNotStale(1); // version attendue périmée
    }

    /** Un snapshot de version est immuable (write-once). */
    public function test_need_version_snapshot_is_immutable(): void
    {
        $need = $this->need('approved');
        $version = NeedVersion::query()->create([
            'need_id' => $need->id, 'version_no' => 1, 'version_label' => $need->reference.'-V1',
            'snapshot_status' => 'approved', 'subject' => $need->subject, 'estimated_amount' => 1000,
        ]);

        $this->expectException(\RuntimeException::class);
        $version->update(['subject' => 'altéré']);
    }

    /** Le journal de modifications est créable et typé. */
    public function test_need_modification_journal(): void
    {
        $need = $this->need('approved');
        $mod = NeedModification::query()->create([
            'need_id' => $need->id, 'type' => 'revision', 'status' => 'requested',
            'reason' => 'Correction du montant', 'requested_at' => now(),
            'unlocked_fields' => ['estimated_amount'], 'impact' => ['committed' => 0],
        ]);

        $this->assertSame('revision', $mod->typeEnum()?->value);
        $this->assertSame('requested', $mod->statusEnum()?->value);
        $this->assertSame(['estimated_amount'], $mod->unlocked_fields);
        $this->assertSame(1, $need->modifications()->count());
    }

    /** La NeedPolicy combine permission + périmètre + statut. */
    public function test_need_policy_abilities(): void
    {
        $need = $this->need('approved');
        $need->update(['organization_unit_id' => Need::query()->firstOrFail()->organization_unit_id]);

        $admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->assertTrue(Gate::forUser($admin)->allows('requestRevision', $need));
        $this->assertTrue(Gate::forUser($admin)->allows('compareVersions', $need));

        // Un besoin éditable (brouillon) ne peut pas être « révisé » (révision = validé uniquement).
        $draft = $this->need('draft');
        $draft->update(['organization_unit_id' => $need->organization_unit_id]);
        $this->assertFalse(Gate::forUser($admin)->allows('requestRevision', $draft));
    }
}
