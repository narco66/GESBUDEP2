<?php

namespace App\Services\ThirdParty;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\ThirdParty;
use App\Models\ThirdPartyDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Gestion documentaire des tiers (Lot 4) : rattachement de pièces (avec archivage GED immuable optionnel
 * + empreinte), suivi du statut d'expiration (valide / bientôt expiré / expiré) et détection des pièces
 * à renouveler. Un tiers peut exiger certains types de pièces valides pour être pleinement qualifié.
 */
class ThirdPartyDocumentService
{
    public const GED_TYPE_CODE = 'PIECE_TIERS';

    /** Fenêtre (jours) en deçà de laquelle une pièce est jugée « bientôt expirée ». */
    private const EXPIRING_DAYS = 30;

    /**
     * Rattache une pièce au tiers. Si un contenu binaire est fourni, il est archivé dans la GED en
     * version scellée et l'empreinte SHA-256 est calculée. Le statut découle de la date d'expiration.
     */
    public function attach(ThirdParty $tp, array $data, ?string $bytes, string $userId): ThirdPartyDocument
    {
        return DB::transaction(function () use ($tp, $data, $bytes, $userId) {
            $documentId = null;
            $hash = null;
            if ($bytes !== null && $bytes !== '') {
                [$documentId, $hash] = $this->archive($tp, $data, $bytes, $userId);
            }

            return ThirdPartyDocument::query()->create([
                'third_party_id' => $tp->id,
                'doc_type' => $data['doc_type'],
                'label' => $data['label'] ?? null,
                'number' => $data['number'] ?? null,
                'issue_date' => $data['issue_date'] ?? null,
                'expiry_date' => $data['expiry_date'] ?? null,
                'status' => $this->computeStatus($data['expiry_date'] ?? null),
                'version' => 1,
                'confidentiality' => $data['confidentiality'] ?? 'internal',
                'document_id' => $documentId,
                'sha256' => $hash,
                'original_name' => $data['original_name'] ?? null,
                'uploaded_by' => $userId,
                'notes' => $data['notes'] ?? null,
            ]);
        });
    }

    /** Statut d'une pièce en fonction de sa date d'expiration : valid | expiring | expired. */
    public function computeStatus(mixed $expiry): string
    {
        if (! $expiry) {
            return 'valid';
        }
        $date = $expiry instanceof \DateTimeInterface ? Carbon::instance($expiry) : Carbon::parse($expiry);

        return match (true) {
            $date->isPast() => 'expired',
            $date->lte(now()->addDays(self::EXPIRING_DAYS)) => 'expiring',
            default => 'valid',
        };
    }

    /** Recalcule le statut de toutes les pièces datées. Renvoie le nombre de pièces désormais expirées. */
    public function refreshStatuses(): int
    {
        $expired = 0;
        ThirdPartyDocument::query()->whereNotNull('expiry_date')->chunkById(200, function ($docs) use (&$expired) {
            foreach ($docs as $doc) {
                $status = $this->computeStatus($doc->expiry_date);
                if ($status !== $doc->status) {
                    $doc->update(['status' => $status]);
                }
                if ($status === 'expired') {
                    $expired++;
                }
            }
        });

        return $expired;
    }

    /** Pièces bientôt expirées (≤ N jours) et non encore expirées. */
    public function expiringSoon(int $days = self::EXPIRING_DAYS): Builder
    {
        return ThirdPartyDocument::query()
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '>=', now()->toDateString())
            ->whereDate('expiry_date', '<=', now()->addDays($days)->toDateString());
    }

    /** Pièces déjà expirées. */
    public function expired(): Builder
    {
        return ThirdPartyDocument::query()
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<', now()->toDateString());
    }

    /** Le tiers possède-t-il une pièce valide (non expirée) du type demandé ? */
    public function hasValidDocument(ThirdParty $tp, string $docType): bool
    {
        return $tp->documents()
            ->where('doc_type', $docType)
            ->whereIn('status', ['valid', 'expiring'])
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', now()->toDateString()))
            ->exists();
    }

    /**
     * Archive le contenu de la pièce dans la GED (Document + version scellée + lien tiers).
     *
     * @return array{0: string, 1: string} [document_id, sha256]
     */
    private function archive(ThirdParty $tp, array $data, string $bytes, string $userId): array
    {
        $type = DocumentType::query()->firstOrCreate(
            ['code' => self::GED_TYPE_CODE],
            ['label' => 'Pièce de tiers', 'module' => 'M14', 'is_mandatory' => false],
        );

        $hash = hash('sha256', $bytes);
        $key = sprintf('documents/tiers/%s/%s.bin', $tp->id, $hash);
        Storage::disk('local')->put($key, $bytes);

        $document = Document::query()->create([
            'exercise_id' => null,
            'document_type_id' => $type->id,
            'title' => ($data['label'] ?? $data['doc_type']).' — '.$tp->code,
            'classification' => $data['confidentiality'] ?? 'internal',
            'current_version_no' => 1,
            'legal_hold' => true,
            'status' => 'final',
        ]);

        DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version_no' => 1,
            'storage_key' => $key,
            'original_name' => $data['original_name'] ?? ($data['doc_type'].'-'.$tp->code),
            'mime_type' => $data['mime_type'] ?? 'application/octet-stream',
            'size_bytes' => strlen($bytes),
            'sha256' => $hash,
            'uploaded_by' => $userId,
            'uploaded_at' => now(),
        ]);

        DocumentLink::query()->create([
            'document_id' => $document->id,
            'entity_type' => 'ThirdParty',
            'entity_id' => $tp->id,
            'relation_type' => 'piece_tiers',
            'is_mandatory' => false,
        ]);

        return [$document->id, $hash];
    }
}
