<?php

namespace App\Services\Ged;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\User;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DocumentService
{
    /** Extensions autorisées à l'entrée de la GED (défense en profondeur, complète la règle mimes). */
    public const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'];

    public function upload(
        UploadedFile $file,
        string $title,
        User $user,
        ?string $typeCode = null,
        ?string $exerciseId = null,
    ): Document {
        return DB::transaction(function () use ($file, $title, $user, $typeCode, $exerciseId) {
            $type = $typeCode
                ? DocumentType::query()->where('code', $typeCode)->first()
                : null;

            $exerciseId = $exerciseId ?? Exercise::current()?->id;
            $stored = $this->storeFile($file, $exerciseId);

            $document = Document::query()->create([
                'exercise_id' => $exerciseId,
                'document_type_id' => $type?->id,
                'title' => $title,
                'classification' => 'internal',
                'current_version_no' => 1,
                'status' => 'active',
            ]);

            $this->writeVersion($document, $file, $stored, $user, 1);

            return $document->load(['documentType', 'versions']);
        });
    }

    /**
     * Versionnage IMMUABLE : ajoute une nouvelle version à un document existant sans jamais
     * altérer les versions antérieures (write-once). Le numéro de version est incrémenté et
     * devient la version courante ; l'historique reste intégralement conservé et téléchargeable.
     */
    public function addVersion(Document $document, UploadedFile $file, User $user): DocumentVersion
    {
        return DB::transaction(function () use ($document, $file, $user) {
            $stored = $this->storeFile($file, $document->exercise_id);
            $nextNo = (int) $document->versions()->max('version_no') + 1;

            $version = $this->writeVersion($document, $file, $stored, $user, $nextNo);
            $document->update(['current_version_no' => $nextNo]);

            return $version;
        });
    }

    public function linkToEntity(Document $document, Model $entity, string $relationType = 'attachment', bool $mandatory = false): DocumentLink
    {
        return DocumentLink::query()->create([
            'document_id' => $document->id,
            'entity_type' => class_basename($entity),
            'entity_id' => $entity->getKey(),
            'relation_type' => $relationType,
            'is_mandatory' => $mandatory,
        ]);
    }

    public function uploadAndLink(
        UploadedFile $file,
        string $title,
        Model $entity,
        User $user,
        ?string $typeCode = null,
    ): Document {
        $document = $this->upload($file, $title, $user, $typeCode, $entity->getAttribute('exercise_id'));
        $this->linkToEntity($document, $entity);

        return $document;
    }

    /** @return Collection<int, Document> */
    public function forEntity(Model $entity): Collection
    {
        $links = DocumentLink::query()
            ->where('entity_type', class_basename($entity))
            ->where('entity_id', $entity->getKey())
            ->pluck('document_id');

        return Document::query()
            ->whereIn('id', $links)
            ->with(['documentType', 'versions.uploader'])
            ->get();
    }

    /**
     * Contrôle d'accès par périmètre organisationnel (anti-IDOR). Un document rattaché à des
     * besoins n'est accessible que si AU MOINS un de ces besoins est dans le périmètre de
     * l'utilisateur ; un document sans rattachement « Need » relève de la seule permission.
     */
    public function userCanAccess(Document $document, User $user): bool
    {
        $needIds = DocumentLink::query()
            ->where('document_id', $document->id)
            ->where('entity_type', 'Need')
            ->pluck('entity_id');

        if ($needIds->isEmpty()) {
            return true;
        }

        return app(OrganizationScopeService::class)
            ->scopeNeeds(Need::query(), $user)
            ->whereIn('id', $needIds)
            ->exists();
    }

    public function downloadPath(Document $document): ?string
    {
        $version = $document->latestVersion();
        if (! $version) {
            return null;
        }

        return Storage::disk('local')->path($version->storage_key);
    }

    /**
     * Empreinte + stockage privé du fichier. La clé est dérivée du SHA-256 (contenu identique →
     * même objet stocké, sans duplication) sous le disque privé « local » (hors racine web).
     *
     * @return array{hash: string, key: string}
     */
    private function storeFile(UploadedFile $file, ?string $exerciseId): array
    {
        $this->assertAllowed($file);

        $hash = hash_file('sha256', $file->getRealPath());
        $storageKey = sprintf(
            'documents/%s/%s/%s',
            $exerciseId ?? 'global',
            now()->format('Y/m'),
            $hash.'.'.strtolower($file->getClientOriginalExtension())
        );

        Storage::disk('local')->put($storageKey, file_get_contents($file->getRealPath()));

        return ['hash' => $hash, 'key' => $storageKey];
    }

    /** @param array{hash: string, key: string} $stored */
    private function writeVersion(Document $document, UploadedFile $file, array $stored, User $user, int $versionNo): DocumentVersion
    {
        return DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version_no' => $versionNo,
            'storage_key' => $stored['key'],
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $file->getSize(),
            'sha256' => $stored['hash'],
            'uploaded_by' => $user->id,
            'uploaded_at' => now(),
        ]);
    }

    private function assertAllowed(UploadedFile $file): void
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'uploadFile' => 'Type de fichier non autorisé. Formats acceptés : '.implode(', ', self::ALLOWED_EXTENSIONS).'.',
            ]);
        }
    }
}
