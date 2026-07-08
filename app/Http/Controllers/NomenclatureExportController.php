<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\NomenclatureItem;
use App\Models\NomenclatureVersion;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export de la Nomenclature budgétaire par nature économique (CSV / PDF).
 * Reproduit la structure hiérarchique du document institutionnel
 * (Titre → Article → Paragraphe → Rubrique → Intitulé).
 */
class NomenclatureExportController extends Controller
{
    public function csv(): StreamedResponse
    {
        $this->authorize('nomenclature.view');
        [$exercise, $rows] = $this->rows();

        $filename = 'nomenclature-'.($exercise?->fiscal_year ?? 'courante').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM UTF-8
            fputcsv($out, ['Titre', 'Article', 'Paragraphe', 'Rubrique', 'Intitulé'], ';');
            foreach ($rows as $r) {
                fputcsv($out, [$r['titre'], $r['article'], $r['paragraphe'], $r['rubrique'], $r['label']], ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pdf()
    {
        $this->authorize('nomenclature.view');
        [$exercise, $rows] = $this->rows();

        $code = 'RPT-NOM-ECO';
        $pdf = Pdf::loadView('pdf.nomenclature', [
            'exercise' => $exercise,
            'rows' => $rows,
            'code' => $code,
            'generatedBy' => Auth::user()?->display_name ?? '—',
            'generatedAt' => now(),
            'qr' => Qr::dataUri('CEEAC-GESBUDEP-'.$code.'-'.($exercise?->fiscal_year ?? '')),
        ])->setPaper('a4', 'portrait')->setOption('isPhpEnabled', true);

        return $pdf->download('nomenclature-'.($exercise?->fiscal_year ?? 'courante').'.pdf');
    }

    /**
     * Aplatit l'arbre de la version active en lignes ordonnées (pré-ordre = ordre du document).
     *
     * @return array{0: ?Exercise, 1: array<int, array{titre:string, article:string, paragraphe:string, rubrique:string, label:string, level:int}>}
     */
    private function rows(): array
    {
        $exercise = Exercise::current();
        $version = $exercise
            ? NomenclatureVersion::query()->where('exercise_id', $exercise->id)->where('status', 'active')->first()
            : null;

        if (! $version) {
            return [$exercise, []];
        }

        $items = NomenclatureItem::query()
            ->where('version_id', $version->id)
            ->orderBy('created_at')
            ->get(['id', 'parent_id', 'code', 'account_code', 'label', 'level_no']);

        $childrenOf = $items->groupBy('parent_id');

        $rows = [];
        $walk = function ($parentId) use (&$walk, $childrenOf, &$rows) {
            foreach ($childrenOf->get($parentId, collect()) as $item) {
                $rows[] = [
                    'titre' => $item->level_no === 1 ? $this->titreLabel($item->code) : '',
                    'article' => $item->level_no === 2 ? (string) $item->account_code : '',
                    'paragraphe' => $item->level_no === 3 ? (string) $item->account_code : '',
                    'rubrique' => $item->level_no === 4 ? (string) $item->account_code : '',
                    'label' => (string) $item->label,
                    'level' => (int) $item->level_no,
                ];
                $walk($item->id);
            }
        };
        $walk(null);

        return [$exercise, $rows];
    }

    private function titreLabel(string $code): string
    {
        return match (true) {
            (bool) preg_match('/^R(\d+)$/', $code, $m) => 'Recettes — Titre '.$m[1],
            (bool) preg_match('/^D(\d+)$/', $code, $m) => 'Dépenses — Titre '.$m[1],
            $code === 'RESS' => 'Ressources de financement',
            $code === 'BESF' => 'Besoins de financement',
            default => $code,
        };
    }
}
