<?php

namespace App\Services\Expenditure;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Payment;
use App\Models\User;
use App\Support\Format;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Génération, filigranage et ARCHIVAGE IMMUABLE de la fiche de paiement (Lot 8). Même principe que les
 * autres maillons : dès qu'un paiement devient officiel (exécuté et aval), sa fiche est archivée UNE
 * SEULE FOIS dans la GED en version scellée (legal_hold) — original opposable. Les tirages ultérieurs
 * sont des COPIES filigranées ; un paiement non exécuté produit une édition PROVISOIRE filigranée,
 * jamais archivée. Chaque édition porte l'empreinte + le QR de vérification.
 */
class PaymentDocumentService
{
    public const TYPE_CODE = 'FICHE_PAIEMENT';

    /** États « officiels » du paiement (fiche opposable). */
    private const OFFICIAL = [
        'executed', 'partially_executed', 'in_accounting', 'accounted', 'in_reconciliation',
        'reconciled', 'partially_paid', 'fully_paid', 'paid', 'closed', 'archived',
    ];

    /**
     * @return array{bytes: string, filename: string}
     */
    public function download(Payment $payment, User $user): array
    {
        $ref = $payment->reference;

        if (! in_array($payment->status, self::OFFICIAL, true)) {
            return [
                'bytes' => $this->renderPdf($payment, $this->provisionalWatermark($payment)),
                'filename' => 'paiement-'.$ref.'-provisoire.pdf',
            ];
        }

        if ($this->archivedSheet($payment) === null) {
            $bytes = $this->renderPdf($payment, null); // original scellé : pas de filigrane
            $this->archive($payment, $user, $bytes);

            return ['bytes' => $bytes, 'filename' => 'fiche-paiement-'.$ref.'.pdf'];
        }

        return [
            'bytes' => $this->renderPdf($payment, 'COPIE'),
            'filename' => 'fiche-paiement-'.$ref.'-copie.pdf',
        ];
    }

    public function renderPdf(Payment $payment, ?string $watermark = null): string
    {
        $payment->load([
            'paymentOrder.liquidation.commitment.thirdParty', 'paymentOrder.liquidation.commitment.need.organizationUnit',
            'paymentOrder.liquidation.commitment.need.budgetLine', 'exercise', 'currency', 'withholdings',
            'bankAccount', 'payerAccount', 'mandate',
        ]);

        return Pdf::loadView('pdf.paiement.fiche', [
            'payment' => $payment,
            'd' => $this->buildData($payment),
            'generatedAt' => now(),
            'watermark' => $watermark,
        ])->setPaper('a4', 'portrait')->setOption('isPhpEnabled', true)->output();
    }

    public function provisionalWatermark(Payment $payment): string
    {
        return match (true) {
            in_array($payment->status, ['cancelled', 'rejected', 'rejected_by_bank'], true) => 'ANNULÉ',
            $payment->status === 'to_regularize' => 'À RÉGULARISER',
            $payment->status === 'suspended' => 'SUSPENDU',
            $payment->status === 'scheduled' => 'PROGRAMMÉ',
            in_array($payment->status, ['signed', 'transmitted', 'ready_to_transmit'], true) => 'EN COURS',
            default => 'PROVISOIRE',
        };
    }

    public function archivedSheet(Payment $payment): ?Document
    {
        return Document::query()
            ->whereHas('documentType', fn ($q) => $q->where('code', self::TYPE_CODE))
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'Payment')->where('entity_id', $payment->getKey()))
            ->first();
    }

    public function archive(Payment $payment, User $user, string $bytes): Document
    {
        return DB::transaction(function () use ($payment, $user, $bytes) {
            if (($doc = $this->archivedSheet($payment)) !== null) {
                return $doc;
            }

            $type = DocumentType::query()->firstOrCreate(
                ['code' => self::TYPE_CODE],
                ['label' => 'Fiche de paiement', 'module' => 'M13', 'is_mandatory' => false],
            );

            $hash = hash('sha256', $bytes);
            $key = sprintf('documents/%s/paiements/%s.pdf', $payment->exercise_id ?? 'global', $hash);
            Storage::disk('local')->put($key, $bytes);

            $document = Document::query()->create([
                'exercise_id' => $payment->exercise_id,
                'document_type_id' => $type->id,
                'title' => 'Fiche de paiement '.$payment->reference,
                'classification' => 'internal',
                'current_version_no' => 1,
                'legal_hold' => true,
                'status' => 'final',
            ]);

            DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version_no' => 1,
                'storage_key' => $key,
                'original_name' => 'fiche-paiement-'.$payment->reference.'.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($bytes),
                'sha256' => $hash,
                'uploaded_by' => $user->id,
                'uploaded_at' => now(),
            ]);

            DocumentLink::query()->create([
                'document_id' => $document->id,
                'entity_type' => 'Payment',
                'entity_id' => $payment->getKey(),
                'relation_type' => 'fiche_paiement',
                'is_mandatory' => false,
            ]);

            return $document;
        });
    }

    /** Données d'affichage de la fiche (lecture seule, uniquement pour le rendu PDF). */
    private function buildData(Payment $payment): array
    {
        $order = $payment->paymentOrder;
        $liquidation = $order?->liquidation;
        $commitment = $liquidation?->commitment;
        $need = $commitment?->need;

        $empreinte = 'CEEAC-GESBUDEP-'.$payment->reference.'-'.strtoupper(substr(sha1($payment->id), 0, 6));
        $devise = $payment->currency?->code === 'XAF' ? 'FCFA' : ($payment->currency?->code ?? 'FCFA');

        return [
            'structure' => $need?->organizationUnit?->label ?? '—',
            'objet' => $need?->subject ?? '—',
            'ordonnancement' => $order?->reference ?? '—',
            'mandat' => $order?->mandate_number ?? $payment->mandate?->reference ?? '—',
            'liquidation' => $liquidation?->reference ?? '—',
            'engagement' => $commitment?->reference ?? '—',
            'besoin' => $need?->reference ?? '—',
            'imputation' => $need?->budgetLine?->code ?? '—',
            'tiers' => $order?->beneficiary_name ?? $commitment?->thirdParty?->legal_name ?? '—',
            'tiers_code' => $commitment?->thirdParty?->code,
            'compte' => $payment->bankAccount?->iban_or_account ?? $order?->beneficiary_account ?? '—',
            'banque' => $payment->bankAccount?->bank_name ?? '—',
            'compte_payeur' => $payment->payerAccount?->label ?? '—',
            'montant_lettres' => Format::enLettres((float) $payment->amount, $devise),
            'empreinte' => $empreinte,
            'qr' => Qr::dataUri($empreinte.'|'.Format::money((float) $payment->amount).' FCFA'),
        ];
    }
}
