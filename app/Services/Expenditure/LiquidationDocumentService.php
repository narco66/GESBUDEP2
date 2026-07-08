<?php

namespace App\Services\Expenditure;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Liquidation;
use App\Models\User;
use App\Support\Format;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Génération, filigranage et ARCHIVAGE IMMUABLE de la fiche de liquidation (Lot 8). Même principe
 * que l'Engagement : la fiche d'une liquidation validée est archivée UNE SEULE FOIS dans la GED, en
 * version scellée (legal_hold), au premier tirage — original opposable. Les tirages ultérieurs sont
 * des COPIES filigranées ; une liquidation non validée produit une édition PROVISOIRE filigranée,
 * jamais archivée. Chaque édition porte l'empreinte + le QR de vérification.
 */
class LiquidationDocumentService
{
    public const TYPE_CODE = 'FICHE_LIQUIDATION';

    /** États « officiels » de la liquidation (fiche opposable). */
    private const OFFICIAL = ['validated', 'accounted', 'transmitted', 'partially_ordered', 'fully_ordered'];

    /**
     * @return array{bytes: string, filename: string}
     */
    public function download(Liquidation $liquidation, User $user): array
    {
        $ref = $liquidation->reference;

        if (! in_array($liquidation->status, self::OFFICIAL, true)) {
            return [
                'bytes' => $this->renderPdf($liquidation, $this->provisionalWatermark($liquidation)),
                'filename' => 'liquidation-'.$ref.'-provisoire.pdf',
            ];
        }

        if ($this->archivedSheet($liquidation) === null) {
            $bytes = $this->renderPdf($liquidation, null); // original scellé : pas de filigrane
            $this->archive($liquidation, $user, $bytes);

            return ['bytes' => $bytes, 'filename' => 'fiche-liquidation-'.$ref.'.pdf'];
        }

        return [
            'bytes' => $this->renderPdf($liquidation, 'COPIE'),
            'filename' => 'fiche-liquidation-'.$ref.'-copie.pdf',
        ];
    }

    public function renderPdf(Liquidation $liquidation, ?string $watermark = null): string
    {
        $liquidation->load(['commitment.thirdParty', 'commitment.need.organizationUnit', 'commitment.need.budgetLine', 'exercise', 'currency', 'supplierInvoice']);

        return Pdf::loadView('pdf.liquidation.fiche', [
            'liquidation' => $liquidation,
            'd' => $this->buildData($liquidation),
            'generatedAt' => now(),
            'watermark' => $watermark,
        ])->setPaper('a4', 'portrait')->setOption('isPhpEnabled', true)->output();
    }

    public function provisionalWatermark(Liquidation $liquidation): string
    {
        return match (true) {
            in_array($liquidation->status, ['rejected', 'visa_refused', 'cancelled'], true) => 'ANNULÉ',
            $liquidation->status === 'rectified' => 'RECTIFIÉ',
            $liquidation->status === 'suspended' => 'SUSPENDU',
            default => 'PROVISOIRE',
        };
    }

    public function archivedSheet(Liquidation $liquidation): ?Document
    {
        return Document::query()
            ->whereHas('documentType', fn ($q) => $q->where('code', self::TYPE_CODE))
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'Liquidation')->where('entity_id', $liquidation->getKey()))
            ->first();
    }

    public function archive(Liquidation $liquidation, User $user, string $bytes): Document
    {
        return DB::transaction(function () use ($liquidation, $user, $bytes) {
            if (($doc = $this->archivedSheet($liquidation)) !== null) {
                return $doc;
            }

            $type = DocumentType::query()->firstOrCreate(
                ['code' => self::TYPE_CODE],
                ['label' => 'Fiche de liquidation', 'module' => 'M11', 'is_mandatory' => false],
            );

            $hash = hash('sha256', $bytes);
            $key = sprintf('documents/%s/liquidations/%s.pdf', $liquidation->exercise_id ?? 'global', $hash);
            Storage::disk('local')->put($key, $bytes);

            $document = Document::query()->create([
                'exercise_id' => $liquidation->exercise_id,
                'document_type_id' => $type->id,
                'title' => 'Fiche de liquidation '.$liquidation->reference,
                'classification' => 'internal',
                'current_version_no' => 1,
                'legal_hold' => true,
                'status' => 'final',
            ]);

            DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version_no' => 1,
                'storage_key' => $key,
                'original_name' => 'fiche-liquidation-'.$liquidation->reference.'.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($bytes),
                'sha256' => $hash,
                'uploaded_by' => $user->id,
                'uploaded_at' => now(),
            ]);

            DocumentLink::query()->create([
                'document_id' => $document->id,
                'entity_type' => 'Liquidation',
                'entity_id' => $liquidation->getKey(),
                'relation_type' => 'fiche_liquidation',
                'is_mandatory' => false,
            ]);

            return $document;
        });
    }

    /** Données d'affichage de la fiche (lecture seule, uniquement pour le rendu PDF). */
    private function buildData(Liquidation $liquidation): array
    {
        $commitment = $liquidation->commitment;
        $need = $commitment?->need;

        $empreinte = 'CEEAC-GESBUDEP-'.$liquidation->reference.'-'.strtoupper(substr(sha1($liquidation->id), 0, 6));

        return [
            'structure' => $need?->organizationUnit?->label ?? '—',
            'objet' => $need?->subject ?? '—',
            'engagement' => $commitment?->reference ?? '—',
            'besoin' => $need?->reference ?? '—',
            'imputation' => $need?->budgetLine?->code ?? '—',
            'tiers' => $commitment?->thirdParty?->legal_name ?? '—',
            'tiers_code' => $commitment?->thirdParty?->code,
            'montant_engage' => (float) ($commitment?->netEngagedAmount() ?? 0),
            'montant_lettres' => Format::enLettres((float) $liquidation->net_amount, $liquidation->currency?->code === 'XAF' ? 'FCFA' : ($liquidation->currency?->code ?? 'FCFA')),
            'empreinte' => $empreinte,
            'qr' => Qr::dataUri($empreinte.'|'.Format::money((float) $liquidation->net_amount).' FCFA'),
        ];
    }
}
