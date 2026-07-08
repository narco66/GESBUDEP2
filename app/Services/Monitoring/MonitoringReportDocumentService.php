<?php

namespace App\Services\Monitoring;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Exercise;
use App\Models\User;
use App\Reports\Contracts\ReportInterface;
use App\Reports\ReportRegistry;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Module « Reporting » — Lot 8. Édite un rapport du catalogue en PDF FILIGRANÉ et l'ARCHIVE UNE SEULE
 * FOIS dans la GED en version scellée (legal_hold) — comme les fiches des autres maillons. Le premier
 * tirage d'un rapport (code + exercice) est l'original opposable « VALIDÉ » et déclenche l'archivage ;
 * les tirages ultérieurs sont des « COPIE ». Chaque édition porte un QR de vérification.
 */
class MonitoringReportDocumentService
{
    public const TYPE_CODE = 'RAPPORT_SUIVI';

    public function __construct(private readonly ReportRegistry $registry) {}

    /**
     * @return array{bytes: string, filename: string}
     */
    public function download(string $code, Exercise $exercise, User $user): array
    {
        $report = $this->registry->get($code);
        $slug = str($code)->lower()->slug();

        if ($this->archivedDoc($code, $exercise) === null) {
            $bytes = $this->renderPdf($report, $exercise, 'VALIDÉ');
            $this->archive($code, $report, $exercise, $user, $bytes);

            return ['bytes' => $bytes, 'filename' => "{$slug}-{$exercise->fiscal_year}.pdf"];
        }

        return [
            'bytes' => $this->renderPdf($report, $exercise, 'COPIE'),
            'filename' => "{$slug}-{$exercise->fiscal_year}-copie.pdf",
        ];
    }

    public function renderPdf(ReportInterface $report, Exercise $exercise, ?string $watermark = null): string
    {
        $data = $report->generate($exercise);
        $authId = strtoupper(substr(sha1($report->code().'|'.$exercise->id), 0, 10));

        return Pdf::loadView('reports.pdf', [
            'code' => $report->code(),
            'title' => $report->title(),
            'headers' => $data['headers'],
            'rows' => $data['rows'],
            'meta' => $data['meta'] ?? [],
            'exercise' => $exercise,
            'generatedAt' => now(),
            'generatedBy' => 'Système GESBUDEP',
            'authId' => $authId,
            'qr' => Qr::dataUri('CEEAC-GESBUDEP-'.$report->code().'-'.$exercise->fiscal_year.'|'.$authId),
            'watermark' => $watermark,
        ])->setPaper('a4', 'landscape')->setOption('isPhpEnabled', true)->output();
    }

    public function archivedDoc(string $code, Exercise $exercise): ?Document
    {
        return Document::query()
            ->whereHas('documentType', fn ($q) => $q->where('code', self::TYPE_CODE))
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'Exercise')->where('entity_id', $exercise->id)->where('relation_type', $code))
            ->first();
    }

    public function archive(string $code, ReportInterface $report, Exercise $exercise, User $user, string $bytes): Document
    {
        return DB::transaction(function () use ($code, $report, $exercise, $user, $bytes) {
            if (($doc = $this->archivedDoc($code, $exercise)) !== null) {
                return $doc;
            }

            $type = DocumentType::query()->firstOrCreate(
                ['code' => self::TYPE_CODE],
                ['label' => 'Rapport de suivi', 'module' => 'M14', 'is_mandatory' => false],
            );

            $hash = hash('sha256', $bytes);
            $key = sprintf('documents/%s/rapports/%s.pdf', $exercise->id, $hash);
            Storage::disk('local')->put($key, $bytes);

            $document = Document::query()->create([
                'exercise_id' => $exercise->id,
                'document_type_id' => $type->id,
                'title' => $report->title().' '.$exercise->fiscal_year,
                'classification' => 'internal',
                'current_version_no' => 1,
                'legal_hold' => true,
                'status' => 'final',
            ]);

            DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version_no' => 1,
                'storage_key' => $key,
                'original_name' => str($code)->lower()->slug().'-'.$exercise->fiscal_year.'.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($bytes),
                'sha256' => $hash,
                'uploaded_by' => $user->id,
                'uploaded_at' => now(),
            ]);

            DocumentLink::query()->create([
                'document_id' => $document->id,
                'entity_type' => 'Exercise',
                'entity_id' => $exercise->id,
                'relation_type' => $code,
                'is_mandatory' => false,
            ]);

            return $document;
        });
    }
}
