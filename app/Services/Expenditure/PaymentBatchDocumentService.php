<?php

namespace App\Services\Expenditure;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\PaymentBatch;
use App\Models\User;
use App\Support\Format;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Génération, filigranage et ARCHIVAGE IMMUABLE du bordereau de virements (lot de paiement) transmis à
 * la banque (Lot 8). Dès qu'un lot est transmis, son bordereau est archivé UNE SEULE FOIS dans la GED
 * en version scellée (legal_hold) ; les tirages ultérieurs sont des COPIES filigranées. Un lot non
 * transmis produit une édition PROVISOIRE. Empreinte + QR sur chaque édition.
 */
class PaymentBatchDocumentService
{
    public const TYPE_CODE = 'BORDEREAU_VIREMENTS';

    /** États « officiels » du lot (transmis et aval). */
    private const OFFICIAL = ['transmitted', 'executed', 'partially_executed', 'rejected', 'closed'];

    /**
     * @return array{bytes: string, filename: string}
     */
    public function download(PaymentBatch $batch, User $user): array
    {
        $ref = $batch->reference;

        if (! in_array($batch->status, self::OFFICIAL, true)) {
            return [
                'bytes' => $this->renderPdf($batch, 'PROVISOIRE'),
                'filename' => 'bordereau-virements-'.$ref.'-provisoire.pdf',
            ];
        }

        if ($this->archivedSlip($batch) === null) {
            $bytes = $this->renderPdf($batch, null);
            $this->archive($batch, $user, $bytes);

            return ['bytes' => $bytes, 'filename' => 'bordereau-virements-'.$ref.'.pdf'];
        }

        return [
            'bytes' => $this->renderPdf($batch, 'COPIE'),
            'filename' => 'bordereau-virements-'.$ref.'-copie.pdf',
        ];
    }

    public function renderPdf(PaymentBatch $batch, ?string $watermark = null): string
    {
        $batch->load([
            'exercise', 'payerAccount', 'currency', 'signatures.user',
            'items.payment.paymentOrder.liquidation.commitment.thirdParty', 'items.payment.bankAccount',
        ]);

        return Pdf::loadView('pdf.paiement.bordereau', [
            'batch' => $batch,
            'd' => $this->buildData($batch),
            'generatedAt' => now(),
            'watermark' => $watermark,
        ])->setPaper('a4', 'portrait')->setOption('isPhpEnabled', true)->output();
    }

    public function archivedSlip(PaymentBatch $batch): ?Document
    {
        return Document::query()
            ->whereHas('documentType', fn ($q) => $q->where('code', self::TYPE_CODE))
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'PaymentBatch')->where('entity_id', $batch->getKey()))
            ->first();
    }

    public function archive(PaymentBatch $batch, User $user, string $bytes): Document
    {
        return DB::transaction(function () use ($batch, $user, $bytes) {
            if (($doc = $this->archivedSlip($batch)) !== null) {
                return $doc;
            }

            $type = DocumentType::query()->firstOrCreate(
                ['code' => self::TYPE_CODE],
                ['label' => 'Bordereau de virements', 'module' => 'M13', 'is_mandatory' => false],
            );

            $hash = hash('sha256', $bytes);
            $key = sprintf('documents/%s/bordereaux-virements/%s.pdf', $batch->exercise_id ?? 'global', $hash);
            Storage::disk('local')->put($key, $bytes);

            $document = Document::query()->create([
                'exercise_id' => $batch->exercise_id,
                'document_type_id' => $type->id,
                'title' => 'Bordereau de virements '.$batch->reference,
                'classification' => 'internal',
                'current_version_no' => 1,
                'legal_hold' => true,
                'status' => 'final',
            ]);

            DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version_no' => 1,
                'storage_key' => $key,
                'original_name' => 'bordereau-virements-'.$batch->reference.'.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($bytes),
                'sha256' => $hash,
                'uploaded_by' => $user->id,
                'uploaded_at' => now(),
            ]);

            DocumentLink::query()->create([
                'document_id' => $document->id,
                'entity_type' => 'PaymentBatch',
                'entity_id' => $batch->getKey(),
                'relation_type' => 'bordereau_virements',
                'is_mandatory' => false,
            ]);

            return $document;
        });
    }

    private function buildData(PaymentBatch $batch): array
    {
        $empreinte = 'CEEAC-GESBUDEP-'.$batch->reference.'-'.strtoupper(substr(sha1($batch->id), 0, 6));
        $signatures = $batch->signatures->map(fn ($s) => $s->user?->display_name)->filter()->implode(', ');

        return [
            'compte_payeur' => $batch->payerAccount?->label ?? '—',
            'banque' => $batch->payerAccount?->bank_name ?? '—',
            'transmis_le' => $batch->transmitted_at ? Format::dateHeureFr($batch->transmitted_at) : '—',
            'signataires' => $signatures !== '' ? $signatures : '—',
            'empreinte' => $empreinte,
            'qr' => Qr::dataUri($empreinte.'|'.Format::money((float) $batch->total_amount).' FCFA'),
        ];
    }
}
