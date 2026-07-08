<?php

namespace App\Services\Import;

use App\Models\Exercise;
use App\Models\FundingSource;
use App\Models\ImportError;
use App\Models\ImportJob;
use App\Models\ImportRow;
use App\Models\NomenclatureDimension;
use App\Models\NomenclatureItem;
use App\Models\NomenclatureVersion;
use App\Models\OrganizationUnit;
use App\Models\OrganizationUnitType;
use App\Models\OrganizationVersion;
use App\Models\ThirdParty;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReferentialImportService
{
    public function process(ImportJob $job, UploadedFile $file): ImportJob
    {
        $job->update([
            'status' => 'processing',
            'started_at' => now(),
            'original_filename' => $file->getClientOriginalName(),
            'file_hash' => hash_file('sha256', $file->getRealPath()),
        ]);

        $extension = strtolower($file->getClientOriginalExtension());
        $rows = match ($extension) {
            'csv' => $this->parseCsv($file->getRealPath()),
            'json' => json_decode(file_get_contents($file->getRealPath()), true) ?? [],
            default => throw new \InvalidArgumentException('Format non supporté. Utilisez CSV ou JSON.'),
        };

        if (! is_array($rows) || empty($rows)) {
            return $this->fail($job, 'Fichier vide ou illisible.');
        }

        $job->update(['total_rows' => count($rows)]);

        try {
            DB::transaction(function () use ($job, $rows) {
                foreach ($rows as $index => $row) {
                    $this->processRow($job, $index + 1, $row);
                }
            });

            $accepted = $job->rows()->where('status', 'accepted')->count();
            $rejected = $job->rows()->where('status', 'rejected')->count();

            $job->update([
                'status' => $rejected > 0 && $accepted === 0 ? 'failed' : 'completed',
                'accepted_rows' => $accepted,
                'rejected_rows' => $rejected,
                'completed_at' => now(),
                'report_summary' => "Import terminé : {$accepted} acceptées, {$rejected} rejetées.",
            ]);
        } catch (\Throwable $e) {
            return $this->fail($job, $e->getMessage());
        }

        return $job->fresh();
    }

    private function processRow(ImportJob $job, int $rowNo, array $row): void
    {
        $importRow = ImportRow::query()->create([
            'import_job_id' => $job->id,
            'row_no' => $rowNo,
            'raw_data' => $row,
            'status' => 'pending',
        ]);

        try {
            match ($job->import_type) {
                'organization' => $this->importOrganizationRow($job, $importRow, $row),
                'nomenclature' => $this->importNomenclatureRow($job, $importRow, $row),
                'funding_sources' => $this->importFundingSourceRow($job, $importRow, $row),
                'partners' => $this->importPartnerRow($job, $importRow, $row),
                default => throw new \InvalidArgumentException("Type d'import inconnu : {$job->import_type}"),
            };

            $importRow->update(['status' => 'accepted']);
        } catch (\Throwable $e) {
            $importRow->update(['status' => 'rejected']);
            ImportError::query()->create([
                'import_row_id' => $importRow->id,
                'error_code' => 'IMPORT_ERROR',
                'severity' => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function importOrganizationRow(ImportJob $job, ImportRow $importRow, array $row): void
    {
        $code = trim($row['code'] ?? '');
        $label = trim($row['label'] ?? '');
        $typeCode = trim($row['type_code'] ?? 'direction');
        $parentCode = trim($row['parent_code'] ?? '');

        if ($code === '' || $label === '') {
            throw new \InvalidArgumentException('Code et libellé obligatoires.');
        }

        $version = $this->getOrCreateOrganizationVersion($job->exercise_id);
        $type = OrganizationUnitType::query()->firstOrCreate(
            ['code' => $typeCode],
            ['label' => ucfirst($typeCode), 'hierarchy_level' => 1, 'is_active' => true]
        );

        $parentId = null;
        if ($parentCode !== '') {
            $parent = OrganizationUnit::query()
                ->where('version_id', $version->id)
                ->where('code', $parentCode)
                ->first();
            if (! $parent) {
                throw new \InvalidArgumentException("Parent introuvable : {$parentCode}");
            }
            $parentId = $parent->id;
        }

        $unit = OrganizationUnit::query()->updateOrCreate(
            ['version_id' => $version->id, 'code' => $code],
            [
                'type_id' => $type->id,
                'parent_id' => $parentId,
                'label' => $label,
                'short_label' => $row['short_label'] ?? null,
                'status' => 'active',
            ]
        );

        $importRow->update(['target_type' => OrganizationUnit::class, 'target_id' => $unit->id]);
    }

    private function importNomenclatureRow(ImportJob $job, ImportRow $importRow, array $row): void
    {
        $code = trim($row['code'] ?? '');
        $label = trim($row['label'] ?? '');
        $level = (int) ($row['level_no'] ?? 1);
        $parentCode = trim($row['parent_code'] ?? '');

        if ($code === '' || $label === '') {
            throw new \InvalidArgumentException('Code et libellé obligatoires.');
        }

        $version = $this->getOrCreateNomenclatureVersion($job->exercise_id);

        $parentId = null;
        if ($parentCode !== '') {
            $parent = NomenclatureItem::query()
                ->where('version_id', $version->id)
                ->where('code', $parentCode)
                ->first();
            if (! $parent) {
                throw new \InvalidArgumentException("Parent introuvable : {$parentCode}");
            }
            $parentId = $parent->id;
        }

        $item = NomenclatureItem::query()->updateOrCreate(
            ['version_id' => $version->id, 'code' => $code],
            [
                'parent_id' => $parentId,
                'label' => $label,
                'level_no' => $level,
                'status' => 'active',
            ]
        );

        $importRow->update(['target_type' => NomenclatureItem::class, 'target_id' => $item->id]);
    }

    private function importFundingSourceRow(ImportJob $job, ImportRow $importRow, array $row): void
    {
        $code = trim($row['code'] ?? '');
        $label = trim($row['label'] ?? '');

        if ($code === '' || $label === '') {
            throw new \InvalidArgumentException('Code et libellé obligatoires.');
        }

        $xaf = \App\Models\Currency::query()->where('code', 'XAF')->value('id');

        $source = FundingSource::query()->updateOrCreate(
            ['exercise_id' => $job->exercise_id, 'code' => $code],
            [
                'label' => $label,
                'type' => $row['type'] ?? 'internal',
                'currency_id' => $xaf,
                'planned_amount' => (float) ($row['planned_amount'] ?? 0),
                'status' => $row['status'] ?? 'active',
            ]
        );

        $importRow->update(['target_type' => FundingSource::class, 'target_id' => $source->id]);
    }

    private function importPartnerRow(ImportJob $job, ImportRow $importRow, array $row): void
    {
        $code = trim($row['code'] ?? '');
        $name = trim($row['legal_name'] ?? $row['name'] ?? '');

        if ($code === '' || $name === '') {
            throw new \InvalidArgumentException('Code et nom obligatoires.');
        }

        $partner = ThirdParty::query()->updateOrCreate(
            ['code' => $code],
            [
                'type' => $row['type'] ?? 'bilateral',
                'legal_name' => $name,
                'country_code' => $row['country_code'] ?? null,
                'country_label' => $row['country_label'] ?? null,
                'status' => $row['status'] ?? 'active',
            ]
        );

        $importRow->update(['target_type' => ThirdParty::class, 'target_id' => $partner->id]);
    }

    private function getOrCreateOrganizationVersion(?string $exerciseId): OrganizationVersion
    {
        $exerciseId = $exerciseId ?? Exercise::current()?->id;
        if (! $exerciseId) {
            throw new \RuntimeException('Aucun exercice courant.');
        }

        return OrganizationVersion::query()->firstOrCreate(
            ['exercise_id' => $exerciseId, 'version_no' => 1],
            [
                'status' => 'active',
                'effective_from' => now()->startOfYear(),
            ]
        );
    }

    private function getOrCreateNomenclatureVersion(?string $exerciseId): NomenclatureVersion
    {
        $exerciseId = $exerciseId ?? Exercise::current()?->id;
        if (! $exerciseId) {
            throw new \RuntimeException('Aucun exercice courant.');
        }

        $dimension = NomenclatureDimension::query()->firstOrCreate(
            ['code' => 'economic'],
            ['label' => 'Nomenclature économique', 'hierarchy_enabled' => true, 'exercise_specific' => true]
        );

        return NomenclatureVersion::query()->firstOrCreate(
            ['exercise_id' => $exerciseId, 'dimension_id' => $dimension->id, 'version_no' => 1],
            [
                'status' => 'active',
                'effective_from' => now()->startOfYear(),
            ]
        );
    }

    private function parseCsv(string $path): array
    {
        $rows = [];
        $headers = null;

        if (($handle = fopen($path, 'r')) === false) {
            return [];
        }

        while (($data = fgetcsv($handle, 0, ';')) !== false) {
            if ($headers === null) {
                $headers = array_map(fn ($h) => Str::slug(trim($h), '_'), $data);
                continue;
            }
            if (count(array_filter($data)) === 0) {
                continue;
            }
            $rows[] = array_combine($headers, array_pad($data, count($headers), null));
        }

        fclose($handle);

        return $rows;
    }

    private function fail(ImportJob $job, string $message): ImportJob
    {
        $job->update([
            'status' => 'failed',
            'completed_at' => now(),
            'report_summary' => $message,
        ]);

        return $job;
    }
}
