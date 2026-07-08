<?php

namespace App\Http\Controllers;

use App\Exports\BudgetLinesExport;
use App\Services\Budget\BudgetLedgerService;
use App\Services\Budget\BudgetLineFilter;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export du Budget consolidé (hors PAP + PAP) — CSV / Excel / PDF.
 * Les données exportées sont exactement celles filtrées à l'écran (BudgetLineFilter).
 */
class BudgetExportController extends Controller
{
    public function __construct(private BudgetLineFilter $filter)
    {
    }

    /** @return array{0: mixed, 1: mixed, 2: \Illuminate\Support\Collection} */
    private function resolve(Request $request): array
    {
        $r = $this->filter->apply($request->only(['exercice', 'type', 'dept', 'dir', 'svc', 'activite', 'source', 'statut', 'q']));

        return [$r['exercise'], $r['version'], $r['lines']];
    }

    public function csv(Request $request): StreamedResponse
    {
        $this->authorize('budget.view');
        [$exercise, , $lines] = $this->resolve($request);

        $filename = 'budget-'.($exercise?->fiscal_year ?? 'courant').'.csv';

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($out, ['Type', 'Code', 'Libellé', 'Nature / Activité', 'Source', 'Révisé', 'Exécuté', 'Disponible'], ';');
            foreach ($lines as $line) {
                fputcsv($out, [
                    $line->is_pap ? 'PAP' : 'Hors PAP',
                    $line->code,
                    $line->label,
                    $line->is_pap ? ($line->papItem?->rbmNode?->code ?? '') : ($line->economicItem?->account_code ?? ''),
                    $line->fundingSource?->code ?? '',
                    (int) $line->bal_revised,
                    (int) $line->bal_executed,
                    (int) $line->bal_available,
                ], ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function excel(Request $request)
    {
        $this->authorize('budget.view');
        [$exercise, , $lines] = $this->resolve($request);

        return Excel::download(new BudgetLinesExport($lines), 'budget-'.($exercise?->fiscal_year ?? 'courant').'.xlsx');
    }

    public function pdf(Request $request)
    {
        $this->authorize('budget.view');
        [$exercise, $version, $lines] = $this->resolve($request);

        $groups = [
            'hors_pap' => ['label' => 'Budget hors PAP (par nature)', 'lines' => [], 'total' => 0.0],
            'pap' => ['label' => 'Budget rattaché au PAP', 'lines' => [], 'total' => 0.0],
        ];
        foreach ($lines as $line) {
            $key = $line->is_pap ? 'pap' : 'hors_pap';
            $groups[$key]['lines'][] = [
                'code' => $line->code,
                'label' => $line->label,
                'ref' => $line->is_pap ? ($line->papItem?->rbmNode?->code ?? '') : ($line->economicItem?->account_code ?? ''),
                'revised' => (float) $line->bal_revised,
                'executed' => (float) $line->bal_executed,
                'available' => (float) $line->bal_available,
            ];
            $groups[$key]['total'] += (float) $line->bal_revised;
        }

        $split = $version ? app(BudgetLedgerService::class)->partitionedTotals($version->id) : null;

        $code = 'RPT-BUD-CONS';
        $pdf = Pdf::loadView('pdf.budget', [
            'exercise' => $exercise,
            'groups' => $groups,
            'horsPapTotal' => $groups['hors_pap']['total'],
            'papTotal' => $groups['pap']['total'],
            'displayedTotal' => $groups['hors_pap']['total'] + $groups['pap']['total'],
            'split' => $split,
            'code' => $code,
            'generatedBy' => Auth::user()?->display_name ?? '—',
            'generatedAt' => now(),
            'qr' => Qr::dataUri('CEEAC-GESBUDEP-'.$code.'-'.($exercise?->fiscal_year ?? '')),
        ])->setPaper('a4', 'portrait')->setOption('isPhpEnabled', true);

        return $pdf->download('budget-'.($exercise?->fiscal_year ?? 'courant').'.pdf');
    }
}
