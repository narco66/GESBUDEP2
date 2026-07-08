<?php

namespace App\Livewire\Shared;

use App\Models\DocumentType;
use App\Models\Need;
use App\Services\Ged\DocumentService;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use Livewire\WithFileUploads;

class DocumentAttachments extends Component
{
    use WithFileUploads;

    public string $entityType;

    public string $entityId;

    /** Fichiers sélectionnés pour l'ajout (plusieurs pièces possibles en une fois). */
    public array $uploadFiles = [];

    public string $uploadTitle = '';

    public ?string $uploadTypeCode = null;

    // Ajout d'une nouvelle version à un document existant (versionnage immuable).
    public ?string $versionTargetId = null;

    public $versionFile;

    /** Liste des extensions acceptées (whitelist alignée sur DocumentService). */
    private function allowedExtensions(): string
    {
        return implode(',', DocumentService::ALLOWED_EXTENSIONS);
    }

    public function mount(string $entityType, string $entityId): void
    {
        $this->entityType = $entityType;
        $this->entityId = $entityId;
        $this->authorize('documents.view');
        // Résolution scopée dès le montage : interdit d'attacher un composant à une entité hors périmètre.
        $this->resolveEntity();
    }

    /**
     * Auto-persistance : dès qu'une (ou plusieurs) pièce(s) est déposée dans la zone, elle est
     * immédiatement enregistrée et rattachée. Corrige le cas où des pièces sélectionnées mais jamais
     * « ajoutées » manuellement étaient perdues à la navigation/soumission (elles semblaient disparaître).
     */
    public function updatedUploadFiles(): void
    {
        if (empty($this->uploadFiles)) {
            return;
        }

        $this->upload(app(DocumentService::class));
    }

    /** Ajoute une ou PLUSIEURS pièces jointes en une seule opération. */
    public function upload(DocumentService $service): void
    {
        $this->authorize('documents.upload');

        $exts = $this->allowedExtensions();
        $this->validate([
            'uploadFiles' => 'required|array|min:1|max:20',
            'uploadFiles.*' => "file|max:10240|extensions:{$exts}",
            'uploadTitle' => 'nullable|string|max:255',
            'uploadTypeCode' => 'nullable|string|max:60',
        ], [
            'uploadFiles.required' => 'Sélectionnez au moins un fichier.',
            'uploadFiles.*.extensions' => 'Format non autorisé. Acceptés : '.$exts.'.',
            'uploadFiles.*.max' => 'Chaque fichier ne doit pas dépasser 10 Mo.',
        ]);

        $entity = $this->resolveEntity();
        $single = count($this->uploadFiles) === 1;

        foreach ($this->uploadFiles as $file) {
            // Titre saisi appliqué uniquement à un envoi unitaire ; sinon nom d'origine du fichier.
            $title = ($single && trim($this->uploadTitle) !== '') ? $this->uploadTitle : $file->getClientOriginalName();
            $service->uploadAndLink($file, $title, $entity, auth()->user(), $this->uploadTypeCode);
        }

        $count = count($this->uploadFiles);
        $this->reset(['uploadFiles', 'uploadTitle', 'uploadTypeCode']);
        session()->flash('doc_success', $count > 1 ? "{$count} documents ajoutés." : 'Document ajouté.');
    }

    /** Retire un fichier de la sélection avant envoi. */
    public function removeUploadFile(int $index): void
    {
        unset($this->uploadFiles[$index]);
        $this->uploadFiles = array_values($this->uploadFiles);
    }

    public function startVersion(string $documentId): void
    {
        $this->authorize('documents.upload');
        $this->versionTargetId = $documentId;
        $this->reset('versionFile');
    }

    public function cancelVersion(): void
    {
        $this->reset(['versionTargetId', 'versionFile']);
    }

    public function uploadNewVersion(DocumentService $service): void
    {
        $this->authorize('documents.upload');
        $exts = $this->allowedExtensions();
        $this->validate(
            ['versionFile' => "required|file|max:10240|extensions:{$exts}"],
            ['versionFile.extensions' => 'Format non autorisé. Acceptés : '.$exts.'.'],
        );

        // Le document ciblé doit être rattaché à l'entité courante (elle-même dans le périmètre).
        $document = $service->forEntity($this->resolveEntity())->firstWhere('id', $this->versionTargetId);
        abort_if($document === null, 404);

        $service->addVersion($document, $this->versionFile, auth()->user());

        $this->reset(['versionTargetId', 'versionFile']);
        session()->flash('doc_success', 'Nouvelle version ajoutée.');
    }

    public function render(DocumentService $service)
    {
        return view('livewire.shared.document-attachments', [
            'documents' => $service->forEntity($this->resolveEntity()),
            'documentTypes' => DocumentType::query()->orderBy('label')->get(),
        ]);
    }

    private function resolveEntity(): Model
    {
        // Périmètre organisationnel appliqué aux besoins (anti-IDOR) ; autres entités : accès direct.
        if ($this->entityType === 'Need') {
            return app(OrganizationScopeService::class)
                ->scopeNeeds(Need::query())
                ->findOrFail($this->entityId);
        }

        $class = 'App\\Models\\'.$this->entityType;

        return $class::query()->findOrFail($this->entityId);
    }
}
