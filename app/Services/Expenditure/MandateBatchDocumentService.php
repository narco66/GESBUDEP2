<?php

namespace App\Services\Expenditure;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\MandateBatch;
use App\Models\User;
use App\Support\Format;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Génération, filigranage et ARCHIVAGE IMMUABLE du bordereau de transmission des mandats (Lot 8).
 * Dès qu'un bordereau est transmis, il est archivé UNE SEULE FOIS dans la GED en version scellée
 * (legal_hold) — original opposable ; les tirages ultérieurs sont des COPIES filigranées. Un
 * bordereau en préparation produit une édition PROVISOIRE, jamais archivée. Empreinte + QR sur
 * chaque édition.
 */
class MandateBatchDocumentService
{
    public const TYPE_CODE = 'BORDEREAU_MANDATS';

    /** États « officiels » du bordereau (transmis et aval). */
    private const OFFICIAL = ['transmitted', 'acknowledged', 'taken_charge', 'partially_taken_charge', 'returned', 'closed'];

    /**
     * @return array{bytes: string, filename: string}
     */
    public function download(MandateBatch $batch, User $user): array
    {
        $ref = $batch->reference;

        if (! in_array($batch->status, self::OFFICIAL, true)) {
            return [
                'bytes' => $this->renderPdf($batch, 'PROVISOIRE'),
                'filename' => 'bordereau-'.$ref.'-provisoire.pdf',
            ];
        }

        if ($this->archivedSlip($batch) === null) {
            $bytes = $this->renderPdf($batch, null);
            $this->archive($batch, $user, $bytes);

            return ['bytes' => $bytes, 'filename' => 'bordereau-'.$ref.'.pdf'];
        }

        return [
            'bytes' => $this->renderPdf($batch, 'COPIE'),
            'filename' => 'bordereau-'.$ref.'-copie.pdf',
        ];
    }

    public function renderPdf(MandateBatch $batch, ?string $watermark = null): string
    {
        $batch->load([
            'exercise', 'transmission.transmitter', 'transmission.receiver', 'transmitter', 'acknowledger',
            'items.paymentOrder.liquidation.commitment.thirdParty',
        ]);

        return Pdf::loadView('pdf.ordonnancement.bordereau', [
            'batch' => $batch,
            'd' => $this->buildData($batch),
            'generatedAt' => now(),
            'watermark' => $watermark,
        ])->setPaper('a4', 'portrait')->setOption('isPhpEnabled', true)->output();
    }

    public function archivedSlip(MandateBatch $batch): ?Document
    {
        return Document::query()
            ->whereHas('documentType', fn ($q) => $q->where('code', self::TYPE_CODE))
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'MandateBatch')->where('entity_id', $batch->getKey()))
            ->first();
    }

    public function archive(MandateBatch $batch, User $user, string $bytes): Document
    {
        return DB::transaction(function () use ($batch, $user, $bytes) {
            if (($doc = $this->archivedSlip($batch)) !== null) {
                return $doc;
            }

            $type = DocumentType::query()->firstOrCreate(
                ['code' => self::TYPE_CODE],
                ['label' => 'Bordereau de transmission des mandats', 'module' => 'M12', 'is_mandatory' => false],
            );

            $hash = hash('sha256', $bytes);
            $key = sprintf('documents/%s/bordereaux/%s.pdf', $batch->exercise_id ?? 'global', $hash);
            Storage::disk('local')->put($key, $bytes);

            $document = Document::query()->create([
                'exercise_id' => $batch->exercise_id,
                'document_type_id' => $type->id,
                'title' => 'Bordereau de mandats '.$batch->reference,
                'classification' => 'internal',
                'current_version_no' => 1,
                'legal_hold' => true,
                'status' => 'final',
            ]);

            DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version_no' => 1,
                'storage_key' => $key,
                'original_name' => 'bordereau-'.$batch->reference.'.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($bytes),
                'sha256' => $hash,
                'uploaded_by' => $user->id,
                'uploaded_at' => now(),
            ]);

            DocumentLink::query()->create([
                'document_id' => $document->id,
                'entity_type' => 'MandateBatch',
                'entity_id' => $batch->getKey(),
                'relation_type' => 'bordereau_mandats',
                'is_mandatory' => false,
            ]);

            return $document;
        });
    }

    private function buildData(MandateBatch $batch): array
    {
        $empreinte = 'CEEAC-GESBUDEP-'.$batch->reference.'-'.strtoupper(substr(sha1($batch->id), 0, 6));

        return [
            'transmis_par' => $batch->transmitter?->display_name ?? $batch->transmission?->transmitter?->display_name ?? '—',
            'transmis_le' => $batch->transmitted_at ? Format::dateHeureFr($batch->transmitted_at) : '—',
            'recu_par' => $batch->acknowledger?->display_name ?? $batch->transmission?->receiver?->display_name ?? '—',
            'recu_le' => $batch->acknowledged_at ? Format::dateHeureFr($batch->acknowledged_at) : '—',
            'canal' => $batch->transmission?->channel ?? '—',
            'empreinte' => $empreinte,
            'qr' => Qr::dataUri($empreinte.'|'.Format::money((float) $batch->total_amount).' FCFA'),
        ];
    }
}
