<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Reports\ReportRegistry;
use App\Support\Format;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function pdf(string $code, ReportRegistry $registry)
    {
        $this->authorize('reports.export');

        $exercise = Exercise::current();
        abort_unless($exercise, 404, 'Aucun exercice courant.');

        $report = $registry->get($code);
        $this->authorize($report->permission());

        $data = $registry->run($code, $exercise, 'pdf');

        $authId = strtoupper(substr(sha1($code.$exercise->id), 0, 8));
        $empreinte = 'CEEAC-GESBUDEP-'.$code.'-'.$exercise->fiscal_year;

        $pdf = Pdf::loadView('reports.pdf', [
            'title' => $report->title(),
            'code' => $report->code(),
            'exercise' => $exercise,
            'headers' => $data['headers'],
            'rows' => $data['rows'],
            'meta' => $data['meta'],
            'generatedBy' => Auth::user()?->display_name ?? '—',
            'generatedAt' => now(),
            'authId' => $authId,
            'qr' => Qr::dataUri($empreinte),
        ])->setPaper('a4', 'landscape')->setOption('isPhpEnabled', true);

        return $pdf->download($code.'-'.$exercise->fiscal_year.'.pdf');
    }

    public function csv(string $code, ReportRegistry $registry): StreamedResponse
    {
        $this->authorize('reports.export');

        $exercise = Exercise::current();
        abort_unless($exercise, 404, 'Aucun exercice courant.');

        $report = $registry->get($code);
        $this->authorize($report->permission());

        $data = $registry->run($code, $exercise, 'csv');

        $filename = $code.'-'.$exercise->fiscal_year.'.csv';

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($out, $data['headers'], ';');
            foreach ($data['rows'] as $row) {
                fputcsv($out, array_map(fn ($v) => is_numeric($v) ? Format::money($v) : $v, $row), ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
