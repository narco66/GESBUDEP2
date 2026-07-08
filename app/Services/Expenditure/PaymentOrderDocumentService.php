<?php

namespace App\Services\Expenditure;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Support\Format;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Génération, filigranage et ARCHIVAGE IMMUABLE du mandat / ordonnance de paiement (Lot 8). Même
 * principe que l'Engagement et la Liquidation : dès qu'un ordonnancement devient officiel (signé /
 * émis et aval), son mandat est archivé UNE SEULE FOIS dans la GED en version scellée (legal_hold) —
 * original opposable. Les tirages ultérieurs sont des COPIES filigranées ; un ordonnancement non
 * officiel produit une édition PROVISOIRE filigranée, jamais archivée. Chaque édition porte
 * l'empreinte + le QR de vérification.
 */
class PaymentOrderDocumentService
{
    public const TYPE_CODE = 'MANDAT_PAIEMENT';

    /** États « officiels » de l'ordonnancement (mandat opposable). */
    private const OFFICIAL = [
        'signed', 'issued', 'transmitted', 'received', 'accounting_control', 'taken_charge',
        'partially_paid', 'fully_paid', 'paid', 'executed', 'accounted', 'closed', 'archived',
    ];

    /**
     * @return array{bytes: string, filename: string}
     */
    public function download(PaymentOrder $order, User $user): array
    {
        $ref = $order->reference;

        if (! in_array($order->status, self::OFFICIAL, true)) {
            return [
                'bytes' => $this->renderPdf($order, $this->provisionalWatermark($order)),
                'filename' => 'mandat-'.$ref.'-provisoire.pdf',
            ];
        }

        if ($this->archivedMandate($order) === null) {
            $bytes = $this->renderPdf($order, null); // original scellé : pas de filigrane
            $this->archive($order, $user, $bytes);

            return ['bytes' => $bytes, 'filename' => 'mandat-'.$ref.'.pdf'];
        }

        return [
            'bytes' => $this->renderPdf($order, 'COPIE'),
            'filename' => 'mandat-'.$ref.'-copie.pdf',
        ];
    }

    public function renderPdf(PaymentOrder $order, ?string $watermark = null): string
    {
        $order->load([
            'liquidation.commitment.thirdParty', 'liquidation.commitment.need.organizationUnit',
            'liquidation.commitment.need.budgetLine', 'exercise', 'currency', 'withholdings',
            'mandate.signatory', 'mandate.delegation',
        ]);

        return Pdf::loadView('pdf.ordonnancement.mandat', [
            'order' => $order,
            'd' => $this->buildData($order),
            'generatedAt' => now(),
            'watermark' => $watermark,
        ])->setPaper('a4', 'portrait')->setOption('isPhpEnabled', true)->output();
    }

    public function provisionalWatermark(PaymentOrder $order): string
    {
        return match (true) {
            in_array($order->status, ['cancelled', 'rejected', 'visa_refused', 'rejected_by_accountant', 'returned_by_accountant'], true) => 'ANNULÉ',
            $order->status === 'rectified' => 'RECTIFIÉ',
            $order->status === 'reissued' => 'RÉÉMIS',
            $order->status === 'suspended' => 'SUSPENDU',
            $order->status === 'returned' => 'RETOURNÉ',
            default => 'PROVISOIRE',
        };
    }

    public function archivedMandate(PaymentOrder $order): ?Document
    {
        return Document::query()
            ->whereHas('documentType', fn ($q) => $q->where('code', self::TYPE_CODE))
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'PaymentOrder')->where('entity_id', $order->getKey()))
            ->first();
    }

    public function archive(PaymentOrder $order, User $user, string $bytes): Document
    {
        return DB::transaction(function () use ($order, $user, $bytes) {
            if (($doc = $this->archivedMandate($order)) !== null) {
                return $doc;
            }

            $type = DocumentType::query()->firstOrCreate(
                ['code' => self::TYPE_CODE],
                ['label' => 'Mandat de paiement', 'module' => 'M12', 'is_mandatory' => false],
            );

            $hash = hash('sha256', $bytes);
            $key = sprintf('documents/%s/mandats/%s.pdf', $order->exercise_id ?? 'global', $hash);
            Storage::disk('local')->put($key, $bytes);

            $document = Document::query()->create([
                'exercise_id' => $order->exercise_id,
                'document_type_id' => $type->id,
                'title' => 'Mandat de paiement '.$order->reference,
                'classification' => 'internal',
                'current_version_no' => 1,
                'legal_hold' => true,
                'status' => 'final',
            ]);

            DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version_no' => 1,
                'storage_key' => $key,
                'original_name' => 'mandat-'.$order->reference.'.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($bytes),
                'sha256' => $hash,
                'uploaded_by' => $user->id,
                'uploaded_at' => now(),
            ]);

            DocumentLink::query()->create([
                'document_id' => $document->id,
                'entity_type' => 'PaymentOrder',
                'entity_id' => $order->getKey(),
                'relation_type' => 'mandat_paiement',
                'is_mandatory' => false,
            ]);

            return $document;
        });
    }

    /** Données d'affichage du mandat (lecture seule, uniquement pour le rendu PDF). */
    private function buildData(PaymentOrder $order): array
    {
        $liquidation = $order->liquidation;
        $commitment = $liquidation?->commitment;
        $need = $commitment?->need;
        $mandate = $order->mandate;

        $empreinte = 'CEEAC-GESBUDEP-'.$order->reference.'-'.strtoupper(substr(sha1($order->id), 0, 6));
        $devise = $order->currency?->code === 'XAF' ? 'FCFA' : ($order->currency?->code ?? 'FCFA');

        return [
            'structure' => $need?->organizationUnit?->label ?? '—',
            'objet' => $need?->subject ?? '—',
            'engagement' => $commitment?->reference ?? '—',
            'liquidation' => $liquidation?->reference ?? '—',
            'besoin' => $need?->reference ?? '—',
            'imputation' => $need?->budgetLine?->code ?? '—',
            'tiers' => $order->beneficiary_name ?? $commitment?->thirdParty?->legal_name ?? '—',
            'tiers_code' => $commitment?->thirdParty?->code,
            'compte' => $order->beneficiary_account ?? $mandate?->beneficiary_account ?? '—',
            'mandat_num' => $mandate?->reference ?? $order->mandate_number ?? '—',
            'signataire' => $mandate?->signatory?->display_name ?? '—',
            'delegation' => $mandate?->delegation?->reference ?? '—',
            'montant_lettres' => Format::enLettres((float) $order->net_amount, $devise),
            'empreinte' => $empreinte,
            'qr' => Qr::dataUri($empreinte.'|'.Format::money((float) $order->net_amount).' FCFA'),
        ];
    }
}
