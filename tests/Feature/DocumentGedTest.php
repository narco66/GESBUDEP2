<?php

namespace Tests\Feature;

use App\Livewire\Shared\DocumentAttachments;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Expenditure\NeedService;
use App\Services\Ged\DocumentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 5 « État de Besoins » — GED : versionnage immuable & téléchargement contrôlé.
 */
class DocumentGedTest extends TestCase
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
        Storage::fake('local');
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
            'reference' => 'EB-GED-'.(++$this->seq),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $line->id,
            'subject' => 'GED',
            'need_type' => 'goods',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'goods', 'description' => 'x', 'quantity' => 1, 'unit_price' => 1000, 'estimated_amount' => 0]],
        ], $this->admin->id);
    }

    private function scopedUser(OrganizationUnit $org): User
    {
        $u = User::query()->create([
            'username' => 'ged.agent.'.(++$this->seq),
            'email' => 'ged.agent.'.$this->seq.'@ceeac.int',
            'display_name' => 'Agent GED',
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

    private function attach(Need $need, string $name = 'piece.pdf'): Document
    {
        return app(DocumentService::class)->uploadAndLink(
            UploadedFile::fake()->create($name, 50),
            'Pièce jointe',
            $need,
            $this->admin,
        );
    }

    /** Une nouvelle version s'ajoute sans altérer l'historique (write-once). */
    public function test_add_version_appends_and_preserves_history(): void
    {
        $doc = $this->attach($this->needIn($this->orgA));
        $v1Id = $doc->latestVersion()->id;

        app(DocumentService::class)->addVersion($doc, UploadedFile::fake()->create('piece-v2.pdf', 60), $this->admin);

        $fresh = $doc->fresh(['versions']);
        $this->assertSame(2, $fresh->current_version_no);
        $this->assertSame(2, $fresh->versions->count());
        $this->assertTrue($fresh->versions->contains('id', $v1Id), 'La version 1 doit être conservée.');
    }

    /** Une version de document ne peut pas être modifiée. */
    public function test_version_cannot_be_updated(): void
    {
        $doc = $this->attach($this->needIn($this->orgA));

        $this->expectException(\RuntimeException::class);
        $doc->latestVersion()->update(['original_name' => 'renamed.pdf']);
    }

    /** Une version de document ne peut pas être supprimée. */
    public function test_version_cannot_be_deleted(): void
    {
        $doc = $this->attach($this->needIn($this->orgA));

        $this->expectException(\RuntimeException::class);
        $doc->latestVersion()->delete();
    }

    /** Les extensions hors whitelist sont refusées. */
    public function test_disallowed_extension_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(DocumentService::class)->upload(
            UploadedFile::fake()->create('malware.exe', 10),
            'Exécutable',
            $this->admin,
        );
    }

    /** Téléchargement dans le périmètre : réussite + journalisation d'audit. */
    public function test_download_succeeds_and_is_audited(): void
    {
        $doc = $this->attach($this->needIn($this->orgA));

        $this->actingAs($this->admin)
            ->get(route('documents.download', $doc))
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'document.downloaded',
            'entity_id' => $doc->id,
        ]);
    }

    /** Téléchargement hors périmètre : interdit (anti-IDOR). */
    public function test_download_out_of_scope_is_forbidden(): void
    {
        $doc = $this->attach($this->needIn($this->orgB));
        $agentA = $this->scopedUser($this->orgA);

        $this->actingAs($agentA)
            ->get(route('documents.download', $doc))
            ->assertForbidden();
    }

    /** Sans la permission documents.view, le téléchargement est refusé. */
    public function test_download_requires_permission(): void
    {
        $doc = $this->attach($this->needIn($this->orgA));

        $noPerm = User::query()->create([
            'username' => 'sans.perm.ged',
            'email' => 'sans.perm.ged@ceeac.int',
            'display_name' => 'Sans permission',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]); // aucun rôle → aucune permission documents.view

        $this->actingAs($noPerm)
            ->get(route('documents.download', $doc))
            ->assertForbidden();
    }

    /** Un rôle qui consulte le dossier (contrôleur financier) voit les pièces de son périmètre. */
    public function test_validator_role_can_view_attachments(): void
    {
        $need = $this->needIn($this->orgA);
        $this->attach($need);

        $controller = User::query()->create([
            'username' => 'cf.ged',
            'email' => 'cf.ged@ceeac.int',
            'display_name' => 'Contrôleur',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $controller->assignRole('controleur_financier');
        $controller->assignments()->create([
            'organization_unit_id' => $this->orgA->id,
            'start_date' => now()->toDateString(),
            'is_primary' => true,
            'status' => 'active',
        ]);

        Livewire::actingAs($controller)
            ->test(DocumentAttachments::class, ['entityType' => 'Need', 'entityId' => $need->id])
            ->assertOk();
    }

    /** Le composant ajoute PLUSIEURS pièces jointes en une seule opération. */
    public function test_component_uploads_multiple_files_at_once(): void
    {
        $need = $this->needIn($this->orgA);

        Livewire::actingAs($this->admin)
            ->test(DocumentAttachments::class, ['entityType' => 'Need', 'entityId' => $need->id])
            // Dépôt = enregistrement automatique (plus de clic « Ajouter »).
            ->set('uploadFiles', [UploadedFile::fake()->create('a.pdf', 20), UploadedFile::fake()->create('b.png', 20)])
            ->assertHasNoErrors();

        $this->assertSame(2, DocumentLink::query()->where('entity_type', 'Need')->where('entity_id', $need->id)->count());
    }

    /** L'ajout peut être répété (plusieurs envois successifs s'accumulent). */
    public function test_component_upload_can_be_repeated(): void
    {
        $need = $this->needIn($this->orgA);

        $component = Livewire::actingAs($this->admin)
            ->test(DocumentAttachments::class, ['entityType' => 'Need', 'entityId' => $need->id]);

        $component->set('uploadFiles', [UploadedFile::fake()->create('a.pdf', 10)])->assertHasNoErrors();
        $component->set('uploadFiles', [UploadedFile::fake()->create('b.pdf', 10)])->assertHasNoErrors();

        $this->assertSame(2, DocumentLink::query()->where('entity_type', 'Need')->where('entity_id', $need->id)->count());
    }

    /** Une extension non autorisée est rejetée au niveau du composant. */
    public function test_component_rejects_disallowed_extension(): void
    {
        $need = $this->needIn($this->orgA);

        Livewire::actingAs($this->admin)
            ->test(DocumentAttachments::class, ['entityType' => 'Need', 'entityId' => $need->id])
            ->set('uploadFiles', [UploadedFile::fake()->create('malware.exe', 10)])
            ->assertHasErrors('uploadFiles.0');
    }

    /** Intégrité : un fichier altéré n'est pas servi (409). */
    public function test_tampered_file_is_refused(): void
    {
        $doc = $this->attach($this->needIn($this->orgA));
        $version = $doc->latestVersion();

        // Altération du contenu stocké → l'empreinte ne correspond plus.
        Storage::disk('local')->put($version->storage_key, 'contenu falsifié');

        $this->actingAs($this->admin)
            ->get(route('documents.download', $doc))
            ->assertStatus(409);
    }
}
