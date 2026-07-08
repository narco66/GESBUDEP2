<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Services\Monitoring\MonitoringReportDocumentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Édition PDF filigranée et archivée en GED d'un rapport du module de suivi (Lot 8). Réservé aux
 * titulaires de reports.download. Le code de rapport est validé contre le catalogue (registry).
 */
class MonitoringReportSheetController extends Controller
{
    public function __invoke(Request $request, string $code, MonitoringReportDocumentService $service): Response
    {
        $this->authorize('reports.download');

        $exercise = Exercise::current();
        abort_if($exercise === null, 404, 'Aucun exercice courant.');

        // Valide le code contre le catalogue (lève une exception si inconnu).
        try {
            $result = $service->download($code, $exercise, $request->user());
        } catch (\InvalidArgumentException) {
            abort(404, 'Rapport inconnu.');
        }

        return response($result['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
        ]);
    }
}
