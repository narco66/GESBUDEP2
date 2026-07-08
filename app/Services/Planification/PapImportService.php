<?php

namespace App\Services\Planification;

use App\Models\AnnualPerformancePlan;
use App\Models\Exercise;
use App\Models\PapItem;
use App\Models\PapVersion;
use App\Models\RbmNode;
use App\Models\RbmNodeType;
use App\Models\RbmVersion;
use Illuminate\Support\Facades\DB;

/**
 * Importation du Plan Annuel de Performance (PAP) depuis un fichier CSV.
 *
 * Le PAP de la CEEAC est hiérarchique et ses codes sont préfixes :
 *   Pilier (3 chiffres, ex. 201) → Axe (4, 2011) → Produit (5, 20111) → Activité (6, 201111).
 * Le parent d'un code est donc son préfixe (code sans le dernier chiffre) et le
 * niveau RBM = longueur du code − 2 (borné à 4). Le montant retenu est le
 * « Budget 2026 – TOTAL ». Import idempotent : une version PAP dédiée (n° 2026)
 * est reconstruite à chaque exécution.
 */
class PapImportService
{
    /** Version dédiée à l'import (idempotence). */
    public const IMPORT_VERSION_NO = 2026;

    private array $typeByLevel = [];

    /**
     * @return array{piliers:int, axes:int, produits:int, activites:int, total:int, planned:float, version_no:int}
     */
    public function importFromCsv(string $path, ?Exercise $exercise = null): array
    {
        abort_unless(is_file($path), 404, "Fichier introuvable : $path");

        $rows = $this->parseCsv($path);

        return $this->import($rows, $exercise);
    }

    /**
     * @param  array<int, array{code:string, label:?string, amount:float}>  $rows
     */
    public function import(array $rows, ?Exercise $exercise = null): array
    {
        $exercise ??= Exercise::current();
        abort_unless($exercise, 422, 'Aucun exercice budgétaire courant.');

        $this->ensureNodeTypes();

        // 1) Consolidation par code + création des ancêtres manquants.
        $byCode = [];
        foreach ($rows as $r) {
            $code = $r['code'];
            if (! isset($byCode[$code])) {
                $byCode[$code] = ['label' => $r['label'], 'amount' => $r['amount']];
            } else {
                if (empty($byCode[$code]['label']) && ! empty($r['label'])) {
                    $byCode[$code]['label'] = $r['label'];
                }
                if ($byCode[$code]['amount'] === 0.0 && $r['amount'] > 0) {
                    $byCode[$code]['amount'] = $r['amount'];
                }
            }
        }
        foreach (array_keys($byCode) as $code) {
            $c = $code;
            while (strlen($c) > 3) {
                $c = substr($c, 0, -1);
                if (! isset($byCode[$c])) {
                    $byCode[$c] = ['label' => null, 'amount' => 0.0, 'placeholder' => true];
                }
            }
        }

        // 2) Tri : plus court d'abord (ancêtres avant enfants), puis alphabétique.
        uksort($byCode, fn ($a, $b) => (strlen($a) <=> strlen($b)) ?: strcmp($a, $b));

        $counts = ['piliers' => 0, 'axes' => 0, 'produits' => 0, 'activites' => 0];
        $planned = 0.0;

        DB::transaction(function () use ($exercise, $byCode, &$counts, &$planned) {
            // Version RBM + PAP dédiées (reconstruites à chaque import).
            $rbmVersion = RbmVersion::query()->firstOrCreate(
                ['exercise_id' => $exercise->id, 'version_no' => self::IMPORT_VERSION_NO],
                ['status' => 'approved', 'effective_from' => $exercise->start_date]
            );

            $pap = AnnualPerformancePlan::query()->firstOrCreate(
                ['exercise_id' => $exercise->id, 'code' => 'PAP-'.$exercise->fiscal_year],
                ['label' => 'Plan Annuel de Performance '.$exercise->fiscal_year, 'status' => 'approved']
            );

            $papVersion = PapVersion::query()->firstOrCreate(
                ['pap_id' => $pap->id, 'rbm_version_id' => $rbmVersion->id, 'version_no' => self::IMPORT_VERSION_NO],
                ['status' => 'approved', 'approved_at' => now()]
            );

            // Purge de l'import précédent (idempotence).
            PapItem::query()->where('pap_version_id', $papVersion->id)->delete();
            RbmNode::query()->where('version_id', $rbmVersion->id)->delete();

            $pap->update(['current_version_id' => $papVersion->id]);

            $nodeByCode = [];
            foreach ($byCode as $code => $data) {
                $level = min(max(strlen($code) - 2, 1), 4);
                $parentCode = strlen($code) > 3 ? substr($code, 0, -1) : null;
                $parent = $parentCode ? ($nodeByCode[$parentCode] ?? null) : null;

                $label = $data['label'] ?: 'Rubrique '.$code;

                $node = RbmNode::query()->create([
                    'version_id' => $rbmVersion->id,
                    'node_type_id' => $this->typeByLevel[$level],
                    'parent_id' => $parent?->id,
                    'code' => $code,
                    'label' => mb_substr($label, 0, 500),
                    'status' => 'active',
                ]);
                $nodeByCode[$code] = $node;

                // Normalisation des unités en FCFA : le budget des programmes (piliers 201–206)
                // est exprimé en milliers ; la section « Autres dépenses » (209) est déjà en FCFA.
                $factor = str_starts_with($code, '209') ? 1 : 1000;
                $amount = (float) ($data['amount'] ?? 0) * $factor;

                PapItem::query()->create([
                    'pap_version_id' => $papVersion->id,
                    'rbm_node_id' => $node->id,
                    'planned_cost' => $amount,
                    'actual_cost' => 0,
                    'status' => 'active',
                ]);

                // Total = somme des piliers (niveau 1) uniquement, pour éviter le double comptage.
                if ($level === 1) {
                    $planned += $amount;
                }
                match ($level) {
                    1 => $counts['piliers']++,
                    2 => $counts['axes']++,
                    3 => $counts['produits']++,
                    default => $counts['activites']++,
                };
            }
        });

        return [
            ...$counts,
            'total' => array_sum($counts),
            'planned' => $planned,
            'version_no' => self::IMPORT_VERSION_NO,
        ];
    }

    /**
     * Parse le CSV en lignes normalisées {code, label, amount}.
     *
     * @return array<int, array{code:string, label:?string, amount:float}>
     */
    public function parseCsv(string $path): array
    {
        $out = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return $out;
        }

        $first = true;
        while (($row = fgetcsv($handle, 0, ',')) !== false) {
            if ($first) {
                $first = false;

                continue; // en-tête
            }
            // Colonnes de données = column_01..column_13 (après source_file,page,table,source_row).
            $cells = array_map(fn ($c) => $this->fixEncoding(trim((string) $c)), array_slice($row, 4));
            $parsed = $this->parseRow($cells);
            if ($parsed) {
                $out[] = $parsed;
            }
        }
        fclose($handle);

        return $out;
    }

    /**
     * @param  array<int, string>  $cells
     * @return array{code:string, label:?string, amount:float}|null
     */
    private function parseRow(array $cells): ?array
    {
        $joined = implode(' ', $cells);

        // Sauter les en-têtes de tableau.
        if (preg_match('/\bTitre\b.*\bChap\b|PLAN ANNUEL|\bLibell/iu', $joined)) {
            return null;
        }
        if (($cells[6] ?? '') === 'TOTAL') {
            return null;
        }

        // Cas particulier : pilier « embarqué » dans une seule cellule (ex. "201 PILIER 1 … 1 750 000 …").
        if (preg_match('/^(\d{3})\s+PILIER\b/iu', $cells[0], $m)) {
            $code = $m[1];
            $rest = preg_replace('/^\d{3}\s+PILIER\s*\d*\s*/iu', '', $cells[0]);
            // Label = texte avant le premier nombre ; montant = PREMIER nombre groupé (ex. « 1 750 000 »).
            if (preg_match('/^(.*?)\s+(\d{1,3}(?:[\s\x{00a0}]\d{3})*)\b/u', $rest, $mm)) {
                $label = trim($mm[1]);
                $amount = $this->money($mm[2]);
            } else {
                $label = trim($rest);
                $amount = 0.0;
            }

            return ['code' => $code, 'label' => $label ?: null, 'amount' => $amount];
        }

        // Recherche du code (3 à 7 chiffres) dans les premières colonnes.
        $codeIdx = null;
        $code = null;
        foreach (array_slice($cells, 0, 5) as $i => $cell) {
            if (preg_match('/^\d{3,7}$/', $cell)) {
                $code = $cell;
                $codeIdx = $i;
                break;
            }
        }
        if ($code === null) {
            return null;
        }

        // Libellé : première cellule textuelle après le code (hors marqueurs PILIER/AXE).
        $label = null;
        for ($j = $codeIdx + 1; $j < count($cells); $j++) {
            $cell = $cells[$j];
            if ($cell === '' || $this->isMoney($cell)) {
                continue;
            }
            if (preg_match('/^(PILIER|AXES?|Axe)\b/iu', $cell)) {
                continue;
            }
            if (preg_match('/\p{L}{3,}/u', $cell)) {
                $label = $cell;
                break;
            }
        }

        // Montant : premier nombre « monétaire » après le code (Budget 2026 – TOTAL).
        $amount = 0.0;
        for ($j = $codeIdx + 1; $j < count($cells); $j++) {
            if ($this->isMoney($cells[$j])) {
                $amount = $this->money($cells[$j]);
                break;
            }
        }

        return ['code' => $code, 'label' => $label, 'amount' => $amount];
    }

    private function isMoney(string $cell): bool
    {
        return $cell !== '' && preg_match('/^[\d\s\x{00a0}]+$/u', $cell) === 1 && preg_match('/\d/', $cell) === 1;
    }

    private function money(string $cell): float
    {
        $digits = preg_replace('/[^\d]/', '', $cell);
        $value = (float) $digits;

        // Garde-fou : au-delà de 10^15, il s'agit d'une concaténation erronée (montant ignoré).
        return $value >= 1e15 ? 0.0 : $value;
    }

    /** Corrige le double-encodage UTF-8/Latin-1 fréquent des extractions PDF. */
    private function fixEncoding(string $s): string
    {
        if ($s === '') {
            return $s;
        }
        // Si le texte contient des séquences mojibake typiques, retente une conversion.
        if (preg_match('/Ã.|Å|â€/u', $s)) {
            $converted = @mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8');
            if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
                $s = $converted;
            }
        }

        return $s;
    }

    private function ensureNodeTypes(): void
    {
        $types = [
            1 => ['code' => 'impact', 'label' => 'Impact', 'parents' => null],
            2 => ['code' => 'outcome', 'label' => 'Effet', 'parents' => ['impact']],
            3 => ['code' => 'output', 'label' => 'Produit', 'parents' => ['outcome']],
            4 => ['code' => 'activity', 'label' => 'Activité', 'parents' => ['output']],
        ];
        foreach ($types as $level => $t) {
            $type = RbmNodeType::query()->firstOrCreate(
                ['code' => $t['code']],
                ['label' => $t['label'], 'level_no' => $level, 'allowed_parent_types' => $t['parents'], 'is_active' => true]
            );
            $this->typeByLevel[$level] = $type->id;
        }
    }
}
