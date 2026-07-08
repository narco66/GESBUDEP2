<?php

namespace App\Http\Controllers;

use App\Models\Need;
use App\Models\NeedVersion;
use App\Services\Expenditure\NeedVersionDocumentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Édition PDF filigranée et archivée en GED d'une VERSION figée d'expression de besoins (Lot 8).
 * Réservé aux titulaires de needs.compare-versions et à leur périmètre (NeedPolicy::compareVersions).
 */
class NeedVersionSheetController extends Controller
{
    public function __invoke(Request $request, Need $need, int $version, NeedVersionDocumentService $service): Response
    {
        $this->authorize('compareVersions', $need);

        $needVersion = NeedVersion::query()
            ->where('need_id', $need->id)
            ->where('version_no', $version)
            ->firstOrFail();

        $result = $service->download($needVersion, $request->user());

        return response($result['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
        ]);
    }
}
