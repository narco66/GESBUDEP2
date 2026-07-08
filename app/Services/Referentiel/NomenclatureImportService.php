<?php

namespace App\Services\Referentiel;

use App\Models\Exercise;
use App\Models\NomenclatureDimension;
use App\Models\NomenclatureItem;
use App\Models\NomenclatureVersion;
use Illuminate\Support\Facades\DB;

/**
 * Importation de la Nomenclature budgétaire par nature économique (CEEAC).
 *
 * Hiérarchie construite par CONTEXTE (Section → Titre → Article → Paragraphe → Rubrique),
 * car les codes naturels (ex. 741100) se répètent sous plusieurs Titres/sections
 * (globalisées vs fléchées, ressources vs besoins). Le code technique unique est donc
 * préfixé par le discriminant du Titre/section ; le code naturel est conservé dans
 * `account_code` pour l'affichage. La version importée devient la version active
 * (les autres sont archivées), sans supprimer les items référencés par des lignes budgétaires.
 */
class NomenclatureImportService
{
    public const IMPORT_VERSION_NO = 2026;

    /**
     * @return array{titres:int, articles:int, paragraphes:int, rubriques:int, total:int, version_no:int}
     */
    public function importFromFile(string $path, ?Exercise $exercise = null): array
    {
        abort_unless(is_file($path), 404, "Fichier introuvable : $path");

        return $this->import(file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), $exercise);
    }

    /**
     * @param  array<int, string>  $lines
     */
    public function import(array $lines, ?Exercise $exercise = null): array
    {
        $exercise ??= Exercise::current();
        abort_unless($exercise, 422, 'Aucun exercice budgétaire courant.');

        $counts = ['titres' => 0, 'articles' => 0, 'paragraphes' => 0, 'rubriques' => 0];

        DB::transaction(function () use ($exercise, $lines, &$counts) {
            $dimension = NomenclatureDimension::query()->firstOrCreate(
                ['code' => 'economic'],
                ['label' => 'Nomenclature économique', 'hierarchy_enabled' => true, 'exercise_specific' => true]
            );

            // La version importée devient la seule active pour cet exercice + dimension.
            NomenclatureVersion::query()
                ->where('exercise_id', $exercise->id)
                ->where('dimension_id', $dimension->id)
                ->where('status', 'active')
                ->update(['status' => 'archived']);

            $version = NomenclatureVersion::query()->updateOrCreate(
                ['exercise_id' => $exercise->id, 'dimension_id' => $dimension->id, 'version_no' => self::IMPORT_VERSION_NO],
                ['status' => 'active', 'effective_from' => $exercise->start_date]
            );

            // Purge de l'import précédent (idempotence).
            NomenclatureItem::query()->where('version_id', $version->id)->delete();

            $prefix = null;          // R | D | RESS | BESF
            $disc = null;            // discriminant du Titre courant (ex. R1)
            $titre = $article = $paragraphe = null;

            foreach ($lines as $raw) {
                $line = trim($raw);
                if ($line === '' || (str_starts_with($line, '#') && ! str_starts_with($line, '## '))) {
                    continue;
                }

                // Section
                if (str_starts_with($line, '## ')) {
                    $s = trim(substr($line, 3));
                    $titre = $article = $paragraphe = null;
                    if (str_starts_with($s, 'RECETTES')) {
                        $prefix = 'R';
                    } elseif (str_starts_with($s, 'DEPENSES') || str_starts_with($s, 'DÉPENSES')) {
                        $prefix = 'D';
                    } elseif (str_starts_with($s, 'RESSOURCES')) {
                        $prefix = 'RESS';
                        $disc = 'RESS';
                        $titre = $this->makeItem($version->id, null, 'RESS', null, $s, 1);
                        $counts['titres']++;
                    } elseif (str_starts_with($s, 'BESOINS')) {
                        $prefix = 'BESF';
                        $disc = 'BESF';
                        $titre = $this->makeItem($version->id, null, 'BESF', null, $s, 1);
                        $counts['titres']++;
                    }

                    continue;
                }

                // Titre N …
                if (preg_match('/^Titre\s+(\d+)\s+(.+)$/u', $line, $m)) {
                    $disc = $prefix.$m[1];
                    $titre = $this->makeItem($version->id, null, $disc, null, trim($m[2]), 1);
                    $article = $paragraphe = null;
                    $counts['titres']++;

                    continue;
                }

                // Art NN …
                if (preg_match('/^Art\s+(\w+)\s+(.+)$/u', $line, $m)) {
                    $article = $this->makeItem($version->id, $titre?->id, $disc.'-'.$m[1], $m[1], trim($m[2]), 2);
                    $paragraphe = null;
                    $counts['articles']++;

                    continue;
                }

                // Rubrique (6 chiffres)
                if (preg_match('/^(\d{6})\s+(.+)$/u', $line, $m)) {
                    $parent = $paragraphe ?? $article ?? $titre;
                    $this->makeItem($version->id, $parent?->id, $disc.'-'.$m[1], $m[1], trim($m[2]), 4);
                    $counts['rubriques']++;

                    continue;
                }

                // Paragraphe (3 chiffres)
                if (preg_match('/^(\d{3})\s+(.+)$/u', $line, $m)) {
                    $paragraphe = $this->makeItem($version->id, $article?->id, $disc.'-'.$m[1], $m[1], trim($m[2]), 3);
                    $counts['paragraphes']++;

                    continue;
                }
            }
        });

        return [...$counts, 'total' => array_sum($counts), 'version_no' => self::IMPORT_VERSION_NO];
    }

    private function makeItem(string $versionId, ?string $parentId, string $code, ?string $accountCode, string $label, int $level): NomenclatureItem
    {
        return NomenclatureItem::query()->create([
            'version_id' => $versionId,
            'parent_id' => $parentId,
            'code' => mb_substr($code, 0, 30),
            'account_code' => $accountCode ? mb_substr($accountCode, 0, 30) : null,
            'label' => mb_substr($label, 0, 255),
            'level_no' => $level,
            'status' => 'active',
        ]);
    }
}
