<?php

namespace Tests\Feature;

use App\Livewire\Shared\DocumentAttachments;
use App\Models\DocumentLink;
use App\Models\Need;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pièces jointes GED : les fichiers déposés dans la zone sont enregistrés AUTOMATIQUEMENT (correction
 * du cas où des pièces sélectionnées mais non « ajoutées » manuellement disparaissaient), puis
 * apparaissent bien pour l'entité rattachée.
 */
class DocumentAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private Need $need;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->need = Need::query()->firstOrFail();
        $this->author = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    /** Déposer un fichier (sans clic sur un bouton « Ajouter ») l'enregistre et le rattache. */
    public function test_dropped_file_is_auto_persisted(): void
    {
        Livewire::actingAs($this->author)
            ->test(DocumentAttachments::class, ['entityType' => 'Need', 'entityId' => $this->need->id])
            ->set('uploadFiles', [UploadedFile::fake()->create('devis.pdf', 120, 'application/pdf')])
            ->assertHasNoErrors();

        $this->assertSame(1, DocumentLink::query()->where('entity_type', 'Need')->where('entity_id', $this->need->id)->count());
    }

    /** Plusieurs fichiers déposés en une fois sont tous enregistrés. */
    public function test_multiple_dropped_files_all_persisted(): void
    {
        Livewire::actingAs($this->author)
            ->test(DocumentAttachments::class, ['entityType' => 'Need', 'entityId' => $this->need->id])
            ->set('uploadFiles', [
                UploadedFile::fake()->create('devis.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->create('cahier-des-charges.docx', 80, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            ]);

        $this->assertSame(2, DocumentLink::query()->where('entity_type', 'Need')->where('entity_id', $this->need->id)->count());
    }

    /** Les pièces rattachées apparaissent ensuite dans la liste de l'entité. */
    public function test_attached_documents_are_listed(): void
    {
        Livewire::actingAs($this->author)
            ->test(DocumentAttachments::class, ['entityType' => 'Need', 'entityId' => $this->need->id])
            ->set('uploadFiles', [UploadedFile::fake()->create('piece.pdf', 100, 'application/pdf')])
            ->assertSee('piece.pdf');
    }
}
