<?php

namespace App\Services\Expenditure;

use App\Models\Commitment;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\NomenclatureItem;
use App\Models\User;
use App\Services\Budget\BudgetLedgerService;
use App\Services\Workflow\WorkflowService;
use App\Support\Format;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Génération, filigranage et ARCHIVAGE IMMUABLE des documents PDF individuels d'engagement (Lot 8).
 *
 * Principe : le certificat d'un engagement visé est archivé UNE SEULE FOIS dans la GED, en version
 * scellée (legal_hold), au premier tirage — c'est l'original opposable. Les tirages ultérieurs sont
 * des COPIES filigranées régénérées à la volée. Les documents d'engagements non visés sont des
 * éditions PROVISOIRES filigranées, jamais archivées. Chaque édition porte l'empreinte + le QR.
 */
class EngagementCertificateService
{
    /** Type GED de l'original scellé. */
    public const TYPE_CODE = 'CERTIFICAT_ENGAGEMENT';

    public function __construct(
        private readonly BudgetLedgerService $ledger,
        private readonly WorkflowService $workflow,
    ) {}

    /**
     * Prépare le tirage à télécharger selon l'état de l'engagement :
     * - non visé  → édition PROVISOIRE filigranée (jamais archivée) ;
     * - visé, 1er tirage → ORIGINAL scellé, archivé dans la GED (version immuable) ;
     * - visé, tirages suivants → COPIE filigranée régénérée.
     *
     * @return array{bytes: string, filename: string}
     */
    public function download(Commitment $commitment, User $user): array
    {
        $ref = $commitment->reference;

        if ($commitment->status !== 'approved') {
            return [
                'bytes' => $this->renderPdf($commitment, $this->provisionalWatermark($commitment)),
                'filename' => 'engagement-'.$ref.'-provisoire.pdf',
            ];
        }

        $existing = $this->archivedCertificate($commitment);
        if ($existing === null) {
            $bytes = $this->renderPdf($commitment, null); // original : pas de filigrane
            $this->archive($commitment, $user, $bytes);

            return ['bytes' => $bytes, 'filename' => 'certificat-engagement-'.$ref.'.pdf'];
        }

        return [
            'bytes' => $this->renderPdf($commitment, 'COPIE'),
            'filename' => 'certificat-engagement-'.$ref.'-copie.pdf',
        ];
    }

    /** Rendu binaire du PDF du dossier d'engagement, avec filigrane optionnel. */
    public function renderPdf(Commitment $commitment, ?string $watermark = null): string
    {
        $commitment->load([
            'thirdParty', 'contract', 'exercise', 'currency',
            'need.organizationUnit',
            'need.budgetLine.economicItem', 'need.budgetLine.fundingSource', 'need.budgetLine.organizationUnit',
            'need.budgetLine.papItem.rbmNode.parent', 'need.budgetLine.allocation',
            'lines.budgetLine', 'lines.creditReservation',
        ]);

        return Pdf::loadView('pdf.engagement.dossier', [
            'commitment' => $commitment,
            'd' => $this->buildDossier($commitment),
            'generatedAt' => now(),
            'watermark' => $watermark,
        ])->setPaper('a4', 'portrait')->setOption('isPhpEnabled', true)->output();
    }

    /** Filigrane des éditions non définitives selon le statut. */
    public function provisionalWatermark(Commitment $commitment): string
    {
        return match (true) {
            in_array($commitment->status, ['cancelled', 'rejected', 'visa_refused'], true) => 'ANNULÉ',
            $commitment->status === 'reduced' => 'RÉDUIT',
            default => 'PROVISOIRE',
        };
    }

    /** Original scellé déjà archivé pour cet engagement, s'il existe. */
    public function archivedCertificate(Commitment $commitment): ?Document
    {
        return Document::query()
            ->whereHas('documentType', fn ($q) => $q->where('code', self::TYPE_CODE))
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'Commitment')->where('entity_id', $commitment->getKey()))
            ->first();
    }

    /**
     * Archive l'original scellé dans la GED : Document (version unique, legal_hold) + fichier stocké
     * sur le disque privé sous une clé dérivée du SHA-256. Immuable : un seul original par engagement.
     */
    public function archive(Commitment $commitment, User $user, string $bytes): Document
    {
        return DB::transaction(function () use ($commitment, $user, $bytes) {
            // Garde d'unicité DANS la transaction (tirages concurrents) : un seul original scellé.
            if (($doc = $this->archivedCertificate($commitment)) !== null) {
                return $doc;
            }

            $type = DocumentType::query()->firstOrCreate(
                ['code' => self::TYPE_CODE],
                ['label' => 'Certificat d\'engagement', 'module' => 'M10', 'is_mandatory' => false],
            );

            $hash = hash('sha256', $bytes);
            $key = sprintf('documents/%s/certificats/%s.pdf', $commitment->exercise_id ?? 'global', $hash);
            Storage::disk('local')->put($key, $bytes);

            $document = Document::query()->create([
                'exercise_id' => $commitment->exercise_id,
                'document_type_id' => $type->id,
                'title' => 'Certificat d\'engagement '.$commitment->reference,
                'classification' => 'internal',
                'current_version_no' => 1,
                'legal_hold' => true, // scellé : conservation légale, non modifiable
                'status' => 'final',
            ]);

            DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version_no' => 1,
                'storage_key' => $key,
                'original_name' => 'certificat-engagement-'.$commitment->reference.'.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($bytes),
                'sha256' => $hash,
                'uploaded_by' => $user->id,
                'uploaded_at' => now(),
            ]);

            DocumentLink::query()->create([
                'document_id' => $document->id,
                'entity_type' => 'Commitment',
                'entity_id' => $commitment->getKey(),
                'relation_type' => 'certificat',
                'is_mandatory' => false,
            ]);

            return $document;
        });
    }

    /**
     * Construit les données d'affichage du dossier (agrégats en LECTURE SEULE, uniquement pour le
     * rendu PDF — aucune écriture ni règle de gestion).
     */
    private function buildDossier(Commitment $commitment): array
    {
        $need = $commitment->need;
        $line = $need?->budgetLine;
        $balances = $line ? $this->ledger->lineBalances($line) : ['revised' => 0, 'reserved' => 0, 'engaged' => 0, 'available' => 0];

        $imputation = $this->imputationChain($line?->economicItem);
        $rbm = $line?->papItem?->rbmNode;

        $engage = (float) $commitment->total_amount;
        $revised = (float) $balances['revised'];
        $reserved = (float) $balances['reserved'];
        $available = (float) $balances['available'];
        $dispoAvant = $available + $reserved;

        $timeline = $this->workflow->timeline($commitment);
        $history = $timeline->values()->map(fn ($i, $idx) => [
            'n' => $idx + 1,
            'step' => $i['step']->label ?? '—',
            'actor' => $i['actor'] ?? '—',
            'date' => $i['acted_at'] ? Format::dateHeureFr($i['acted_at']) : '—',
            'status' => $i['status'],
        ])->all();

        $documents = DocumentLink::query()
            ->where('entity_type', Commitment::class)
            ->where('entity_id', $commitment->id)
            ->with(['document.documentType', 'document.versions'])
            ->get()
            ->map(function ($link) {
                $v = $link->document?->versions->first();

                return [
                    'name' => $v?->original_name ?? $link->document?->title ?? 'Document',
                    'category' => $link->document?->documentType?->label ?? $link->relation_type,
                    'type' => strtoupper(pathinfo($v?->original_name ?? '', PATHINFO_EXTENSION) ?: 'PDF'),
                    'size' => $v?->size_bytes ? round($v->size_bytes / 1024).' Ko' : '—',
                    'date' => $v?->uploaded_at ? Format::dateHeureFr($v->uploaded_at) : '—',
                ];
            })->all();

        $empreinte = 'CEEAC-GESBUDEP-'.$commitment->reference.'-'.strtoupper(substr(sha1($commitment->id), 0, 6));

        return [
            'structure' => $need?->organizationUnit?->label ?? $line?->organizationUnit?->label ?? '—',
            'source' => $line?->fundingSource?->label ?? '—',
            'objet' => $need?->subject ?? '—',
            'justification' => $need?->justification,
            'reservationRef' => $commitment->lines->first()?->creditReservation?->reference
                ?? ('RES-'.$commitment->exercise?->fiscal_year.'-'.substr($commitment->id, 0, 6)),
            'imputation' => $imputation,
            'pap_activite' => $rbm ? trim(($rbm->code ? $rbm->code.' - ' : '').$rbm->label) : '—',
            'pap_tache' => $rbm?->parent ? trim(($rbm->parent->code ? $rbm->parent->code.' - ' : '').$rbm->parent->label) : '—',
            'fin' => [
                'initial' => $revised,
                'dispo_avant' => $dispoAvant,
                'reserve' => $reserved,
                'engage' => $engage,
                'dispo_apres' => $available,
            ],
            'montant_lettres' => Format::enLettres($engage, $commitment->currency?->code === 'XAF' ? 'FCFA' : ($commitment->currency?->code ?? 'FCFA')),
            'history' => $history,
            'documents' => $documents,
            'empreinte' => $empreinte,
            'qr' => Qr::dataUri($empreinte.'|'.Format::money($engage).' FCFA'),
        ];
    }

    /** Remonte la chaîne d'imputation nomenclature (leaf → racine), indexée par niveau. */
    private function imputationChain(?NomenclatureItem $item): array
    {
        $labels = [1 => 'Chapitre', 2 => 'Article', 3 => 'Paragraphe', 4 => 'Ligne budgétaire'];
        $chain = [];
        $guard = 0;
        while ($item && $guard++ < 6) {
            $chain[$item->level_no] = trim(($item->code ? $item->code.' - ' : '').$item->label);
            $item = $item->parent;
        }

        return collect($labels)->map(fn ($label, $lvl) => ['label' => $label, 'value' => $chain[$lvl] ?? '—'])->values()->all();
    }
}
