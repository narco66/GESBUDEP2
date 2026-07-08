<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\Audit\AuditService;
use App\Services\Ged\DocumentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Téléchargement contrôlé d'une pièce GED (Lot 5). Chaîne de garanties :
 *   1. authentification + permission documents.view ;
 *   2. périmètre organisationnel (le document doit relever d'un besoin accessible) ;
 *   3. intégrité : le fichier stocké doit correspondre à l'empreinte SHA-256 enregistrée ;
 *   4. audit : chaque téléchargement est journalisé (piste inviolable AuditService) ;
 *   5. diffusion depuis le disque PRIVÉ (hors racine web) avec le nom d'origine.
 */
class DocumentDownloadController extends Controller
{
    public function __invoke(
        Request $request,
        Document $document,
        DocumentService $documents,
        AuditService $audit,
        ?int $version = null,
    ): StreamedResponse {
        $this->authorize('documents.view');

        abort_unless($documents->userCanAccess($document, $request->user()), 403);

        $ver = $version
            ? $document->versions()->where('version_no', $version)->first()
            : $document->latestVersion();
        abort_if($ver === null, 404);

        abort_unless(Storage::disk('local')->exists($ver->storage_key), 404);

        // Intégrité : refuse de servir un fichier dont le contenu ne correspond plus à l'empreinte.
        $actual = hash('sha256', Storage::disk('local')->get($ver->storage_key));
        abort_unless(hash_equals($ver->sha256, $actual), 409, 'Intégrité du document compromise.');

        $audit->log('document.downloaded', $document, null, [
            'version_no' => $ver->version_no,
            'sha256' => $ver->sha256,
            'original_name' => $ver->original_name,
        ]);

        return Storage::disk('local')->download(
            $ver->storage_key,
            $ver->original_name,
            ['Content-Type' => $ver->mime_type],
        );
    }
}
