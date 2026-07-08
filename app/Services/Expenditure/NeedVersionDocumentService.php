<?php

namespace App\Services\Expenditure;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\NeedVersion;
use App\Models\User;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Fiche PDF VERSIONNÉE d'une expression de besoins (Lot 8, §6.1). Chaque version figée peut être éditée
 * en PDF filigrané et ARCHIVÉE UNE SEULE FOIS dans la GED en version scellée (legal_hold), avec QR et
 * empreinte. Les tirages ultérieurs sont des COPIES. Les PDF antérieurs restent consultables (une fiche
 * par version) et ne sont jamais écrasés.
 */
class NeedVersionDocumentService
{
    public const TYPE_CODE = 'FICHE_BESOIN_VERSION';

    /**
     * @return array{bytes: string, filename: string}
     */
    public function download(NeedVersion $version, User $user): array
    {
        $slug = str($version->version_label)->lower()->slug();

        if ($this->archivedDoc($version) === null) {
            $bytes = $this->renderPdf($version, 'VALIDÉ');
            $this->archive($version, $user, $bytes);

            return ['bytes' => $bytes, 'filename' => "{$slug}.pdf"];
        }

        return ['bytes' => $this->renderPdf($version, 'COPIE'), 'filename' => "{$slug}-copie.pdf"];
    }

    public function renderPdf(NeedVersion $version, ?string $watermark = null): string
    {
        $version->loadMissing('lines', 'need');
        $authId = strtoupper(substr(sha1($version->id), 0, 10));

        return Pdf::loadView('pdf.besoin.version', [
            'version' => $version,
            'generatedAt' => now(),
            'watermark' => $watermark,
            'qr' => Qr::dataUri('CEEAC-GESBUDEP-'.$version->version_label.'|'.$authId),
        ])->setPaper('a4', 'portrait')->setOption('isPhpEnabled', true)->output();
    }

    public function archivedDoc(NeedVersion $version): ?Document
    {
        return Document::query()
            ->whereHas('documentType', fn ($q) => $q->where('code', self::TYPE_CODE))
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'NeedVersion')->where('entity_id', $version->id))
            ->first();
    }

    public function archive(NeedVersion $version, User $user, string $bytes): Document
    {
        return DB::transaction(function () use ($version, $user, $bytes) {
            if (($doc = $this->archivedDoc($version)) !== null) {
                return $doc;
            }

            $type = DocumentType::query()->firstOrCreate(
                ['code' => self::TYPE_CODE],
                ['label' => 'Fiche de besoin (version)', 'module' => 'M03', 'is_mandatory' => false],
            );

            $exerciseId = $version->need?->exercise_id;
            $hash = hash('sha256', $bytes);
            $key = sprintf('documents/%s/besoins-versions/%s.pdf', $exerciseId ?? 'global', $hash);
            Storage::disk('local')->put($key, $bytes);

            $document = Document::query()->create([
                'exercise_id' => $exerciseId,
                'document_type_id' => $type->id,
                'title' => 'Expression de besoins '.$version->version_label,
                'classification' => 'internal',
                'current_version_no' => 1,
                'legal_hold' => true,
                'status' => 'final',
            ]);

            DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version_no' => 1,
                'storage_key' => $key,
                'original_name' => str($version->version_label)->lower()->slug().'.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($bytes),
                'sha256' => $hash,
                'uploaded_by' => $user->id,
                'uploaded_at' => now(),
            ]);

            DocumentLink::query()->create([
                'document_id' => $document->id,
                'entity_type' => 'NeedVersion',
                'entity_id' => $version->id,
                'relation_type' => 'fiche_version',
                'is_mandatory' => false,
            ]);

            return $document;
        });
    }
}
