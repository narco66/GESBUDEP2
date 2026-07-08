<?php

namespace App\Services\Budget;

use App\Models\Budget;
use App\Models\BudgetAllocation;
use App\Models\BudgetLine;
use App\Models\BudgetLedgerEntry;
use App\Models\BudgetVersion;
use App\Models\CommitmentLine;
use App\Models\CreditReservation;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\NomenclatureItem;
use App\Models\NomenclatureVersion;
use Illuminate\Support\Facades\DB;

/**
 * Importation du Budget (annexe des dépenses par nature) depuis un CSV CEEAC.
 *
 * Robustesse : le code n'est reconnu que dans SA colonne attendue
 * (Chapitre = 2 chiffres, Article = 3, Paragraphe = 4, Code = 5), ce qui filtre
 * automatiquement le bruit d'extraction PDF (lignes de synthèse, fuite de codes PAP
 * en mauvaise colonne). Le montant retenu est le « Budget 2026 – TOTAL » (colonne 7).
 * Seules les lignes FEUILLES (sans code enfant) deviennent des lignes budgétaires,
 * dotées d'une allocation. Import idempotent (version dédiée reconstruite).
 */
class BudgetImportService
{
    public const IMPORT_VERSION_NO = 2026;

    /**
     * @return array{lines:int, total:float, version_no:int}
     */
    public function importFromCsv(string $path, ?Exercise $exercise = null): array
    {
        abort_unless(is_file($path), 404, "Fichier introuvable : $path");

        return $this->import($this->parseCsv($path), $exercise);
    }

    /**
     * @param  array<int, array{code:string, label:?string, amount:float, level:int}>  $rows
     */
    public function import(array $rows, ?Exercise $exercise = null): array
    {
        $exercise ??= Exercise::current();
        abort_unless($exercise, 422, 'Aucun exercice budgétaire courant.');

        $currencyId = Currency::query()->where('code', 'XAF')->value('id') ?? Currency::query()->value('id');
        abort_unless($currencyId, 422, 'Aucune devise configurée.');

        // Consolidation par code.
        $byCode = [];
        foreach ($rows as $r) {
            $c = $r['code'];
            if (! isset($byCode[$c])) {
                $byCode[$c] = $r;
            } else {
                if (empty($byCode[$c]['label']) && ! empty($r['label'])) {
                    $byCode[$c]['label'] = $r['label'];
                }
                if ($byCode[$c]['amount'] === 0.0 && $r['amount'] > 0) {
                    $byCode[$c]['amount'] = $r['amount'];
                }
            }
        }
        $codes = array_keys($byCode);

        // Feuilles = codes sans enfant (aucun code plus long ayant ce préfixe).
        $isLeaf = function (string $code) use ($codes): bool {
            foreach ($codes as $other) {
                if ($other !== $code && strlen($other) > strlen($code) && str_starts_with($other, $code)) {
                    return false;
                }
            }

            return true;
        };

        $version = null;
        $count = 0;
        $total = 0.0;

        DB::transaction(function () use ($exercise, $currencyId, $byCode, $isLeaf, &$version, &$count, &$total) {
            $budget = Budget::query()->firstOrCreate(
                ['exercise_id' => $exercise->id],
                ['code' => 'BUDGET-'.$exercise->fiscal_year, 'label' => 'Budget '.$exercise->fiscal_year, 'status' => 'active']
            );

            $version = BudgetVersion::query()->firstOrCreate(
                ['budget_id' => $budget->id, 'version_no' => self::IMPORT_VERSION_NO],
                ['version_type' => 'initial', 'status' => 'approved']
            );

            $budget->update(['current_version_id' => $version->id]);

            // Purge de l'import précédent (idempotence).
            $lineIds = BudgetLine::query()->where('budget_version_id', $version->id)->pluck('id');
            if ($lineIds->isNotEmpty()) {
                CreditReservation::query()->whereIn('budget_line_id', $lineIds)->delete();
                CommitmentLine::query()->whereIn('budget_line_id', $lineIds)->delete();
                BudgetAllocation::query()->whereIn('budget_line_id', $lineIds)->delete();
                BudgetLedgerEntry::query()->whereIn('budget_line_id', $lineIds)->delete();
                BudgetLine::query()->whereIn('id', $lineIds)->delete();
            }

            // Correspondance nomenclature par nature : lien vers l'item économique dont le
            // account_code est le plus long préfixe du code budgétaire (ex. 66101 → 661).
            $nomVersion = NomenclatureVersion::query()
                ->where('exercise_id', $exercise->id)->where('status', 'active')->first();
            $economicMap = $nomVersion
                ? NomenclatureItem::query()->where('version_id', $nomVersion->id)
                    ->whereNotNull('account_code')->pluck('id', 'account_code')->all()
                : [];

            foreach ($byCode as $code => $data) {
                if (! $isLeaf($code)) {
                    continue;
                }
                $amount = (float) $data['amount'];

                $line = BudgetLine::query()->create([
                    'budget_version_id' => $version->id,
                    'economic_item_id' => $this->resolveEconomic($code, $economicMap),
                    'code' => $code,
                    'label' => mb_substr($data['label'] ?: 'Ligne '.$code, 0, 255),
                    'currency_id' => $currencyId,
                ]);

                BudgetAllocation::query()->create([
                    'budget_line_id' => $line->id,
                    'original_amount' => $amount,
                    'revised_amount' => $amount,
                    'status' => 'active',
                ]);

                $count++;
                $total += $amount;
            }
        });

        return ['lines' => $count, 'total' => $total, 'version_no' => self::IMPORT_VERSION_NO];
    }

    /**
     * Lien budget ↔ nomenclature : renvoie l'id de l'item économique dont le account_code
     * est le plus long préfixe du code budgétaire (ex. 66101 → 661, 60111 → 601, 63111 → 63).
     *
     * @param  array<string, string>  $economicMap  account_code => nomenclature_item_id (UUID)
     */
    private function resolveEconomic(string $code, array $economicMap): ?string
    {
        for ($len = strlen($code); $len >= 2; $len--) {
            $prefix = substr($code, 0, $len);
            if (isset($economicMap[$prefix])) {
                return (string) $economicMap[$prefix];
            }
        }

        return null;
    }

    /**
     * Parse le CSV de l'annexe des dépenses en lignes {code, label, amount, level}.
     *
     * @return array<int, array{code:string, label:?string, amount:float, level:int}>
     */
    public function parseCsv(string $path): array
    {
        $out = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return $out;
        }

        $inDepenses = false;
        $first = true;
        while (($row = fgetcsv($handle, 0, ',')) !== false) {
            if ($first) {
                $first = false;

                continue;
            }
            $cells = array_map(fn ($c) => $this->fixEncoding(trim((string) $c)), array_slice($row, 4));
            $joined = implode(' ', $cells);

            // On ne traite que l'annexe des DÉPENSES (on ignore les recettes).
            if (! $inDepenses) {
                if (preg_match('/EVALUATION DES DEPENSES|DES DEPENSES/iu', $joined)) {
                    $inDepenses = true;
                }

                continue;
            }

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
     * @return array{code:string, label:?string, amount:float, level:int}|null
     */
    private function parseRow(array $cells): ?array
    {
        // Code reconnu uniquement dans sa colonne : Chap(2)=idx1, Art(3)=idx2, Parag(4)=idx3, Code(5)=idx4.
        $positions = [4 => 5, 3 => 4, 2 => 3, 1 => 2]; // idx => longueur attendue → niveau = idx+? on mappe ci-dessous
        $levelOf = [1 => 1, 2 => 2, 3 => 3, 4 => 4];
        $code = null;
        $level = null;
        foreach ([4, 3, 2, 1] as $idx) {
            $expectedLen = $positions[$idx];
            $cell = $cells[$idx] ?? '';
            if (preg_match('/^\d+$/', $cell) && strlen($cell) === $expectedLen) {
                $code = $cell;
                $level = $levelOf[$idx];
                break;
            }
        }
        if ($code === null) {
            return null;
        }

        $label = $cells[5] ?? '';
        if ($label === '' || $this->isMoney($label)) {
            $label = null;
        }

        // Budget 2026 – TOTAL = colonne 7 (idx6). Tolère les cellules « polluées » (label collé).
        $amount = $this->money($cells[6] ?? '');

        return ['code' => $code, 'label' => $label, 'amount' => $amount, 'level' => $level];
    }

    private function isMoney(string $cell): bool
    {
        return $cell !== '' && preg_match('/^[\d\s\x{00a0}\-]+$/u', $cell) === 1 && preg_match('/\d/', $cell) === 1;
    }

    private function money(string $cell): float
    {
        $value = (float) preg_replace('/[^\d]/', '', $cell);

        return $value >= 1e15 ? 0.0 : $value;
    }

    private function fixEncoding(string $s): string
    {
        if ($s !== '' && preg_match('/Ã.|Å|â€/u', $s)) {
            $converted = @mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8');
            if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
                $s = $converted;
            }
        }

        return $s;
    }
}
