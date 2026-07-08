<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\OrganizationUnitType;
use App\Models\OrganizationVersion;
use Illuminate\Database\Seeder;

/**
 * Amorce le référentiel organisationnel consolidé RÉEL de la Commission de la CEEAC
 * (version de référence juin 2026), intégralement.
 *
 * Données : database/data/organization_ceeac.csv (105 structures, de la Communauté aux
 * services/composantes, hiérarchie par parent_code, codes applicatifs institutionnels).
 * Le même fichier est importable via le module d'importation (type « organization »).
 * Idempotent (updateOrCreate par version + code).
 */
class OrganizationSeeder extends Seeder
{
    /** Types de structure et niveau hiérarchique (cf. § 14 du référentiel). */
    private const TYPES = [
        'communaute' => ['label' => 'Communauté', 'level' => 0],
        'commission' => ['label' => 'Commission', 'level' => 1],
        'dept_institutionnel' => ['label' => 'Département institutionnel', 'level' => 2],
        'dept_appui' => ['label' => "Département d'appui et de soutien", 'level' => 2],
        'dept_technique' => ['label' => 'Département technique', 'level' => 2],
        'cabinet' => ['label' => 'Cabinet', 'level' => 3],
        'direction' => ['label' => 'Direction', 'level' => 3],
        'structure_rattachee' => ['label' => 'Structure rattachée', 'level' => 3],
        'etat_major' => ['label' => 'État-Major', 'level' => 3],
        'centre_regional' => ['label' => 'Centre régional', 'level' => 3],
        'bureau' => ['label' => 'Bureau', 'level' => 4],
        'service' => ['label' => 'Service', 'level' => 4],
        'composante' => ['label' => 'Composante', 'level' => 4],
    ];

    public function run(): void
    {
        $exercise = Exercise::current();
        if (! $exercise) {
            $this->command?->warn('OrganizationSeeder ignoré : aucun exercice courant.');

            return;
        }

        $file = database_path('data/organization_ceeac.csv');
        if (! is_file($file)) {
            $this->command?->warn("OrganizationSeeder ignoré : fichier de données introuvable ({$file}).");

            return;
        }

        $version = OrganizationVersion::query()->firstOrCreate(
            ['exercise_id' => $exercise->id, 'version_no' => 1],
            ['status' => 'active', 'effective_from' => $exercise->start_date]
        );

        // Types (niveau hiérarchique correct).
        $typeId = [];
        foreach (self::TYPES as $code => $meta) {
            $typeId[$code] = OrganizationUnitType::query()->updateOrCreate(
                ['code' => $code],
                ['label' => $meta['label'], 'hierarchy_level' => $meta['level'], 'is_active' => true]
            )->id;
        }

        // Unités (ordre parent-avant-enfant garanti par le fichier).
        $handle = fopen($file, 'r');
        fgetcsv($handle, 0, ';'); // en-têtes : code;label;type_code;parent_code;short_label
        $idByCode = [];
        $count = 0;

        while (($row = fgetcsv($handle, 0, ';')) !== false) {
            $code = ltrim(trim((string) ($row[0] ?? '')), "\u{FEFF}");
            if ($code === '') {
                continue;
            }
            $label = trim((string) ($row[1] ?? ''));
            $typeCode = trim((string) ($row[2] ?? 'service'));
            $parentCode = trim((string) ($row[3] ?? ''));
            $shortLabel = trim((string) ($row[4] ?? '')) ?: null;

            $unit = OrganizationUnit::query()->updateOrCreate(
                ['version_id' => $version->id, 'code' => $code],
                [
                    'type_id' => $typeId[$typeCode] ?? $typeId['service'],
                    'parent_id' => $parentCode !== '' ? ($idByCode[$parentCode] ?? null) : null,
                    'label' => $label,
                    'short_label' => $shortLabel,
                    'status' => 'active',
                ]
            );
            $idByCode[$code] = $unit->id;
            $count++;
        }
        fclose($handle);

        $this->command?->info("Référentiel organisationnel importé (version {$version->version_no}) : {$count} structures.");
    }
}
