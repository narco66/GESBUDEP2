<?php

namespace App\Http\Controllers;

use App\Enums\NeedStatus;
use App\Models\DocumentLink;
use App\Models\Need;
use App\Models\NomenclatureItem;
use App\Models\StatusHistory;
use App\Services\Security\OrganizationScopeService;
use App\Support\Format;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Fiche d'expression de besoin au format PDF (Lot 7). Document officiel reprenant l'identification,
 * le rattachement PAP/RBM, l'imputation, la synthèse financière, le détail des lignes, le circuit
 * de validation et la traçabilité (empreinte + QR). Accès : permission needs.view + périmètre.
 */
class NeedSheetController extends Controller
{
    public function __invoke(Need $need): Response
    {
        $this->authorize('needs.view');

        // Périmètre organisationnel (anti-IDOR) : un besoin hors périmètre est inaccessible.
        $inScope = app(OrganizationScopeService::class)
            ->scopeNeeds(Need::query())
            ->whereKey($need->getKey())
            ->exists();
        abort_unless($inScope, 404);

        $need->load([
            'exercise', 'organizationUnit', 'requester', 'validatedBy', 'currency',
            'budgetLine.economicItem', 'budgetLine.fundingSource',
            'papItem.rbmNode.parent', 'papItem.rbmNode.indicators',
            'lines.budgetLine',
        ]);

        $data = $this->buildSheet($need);

        $pdf = Pdf::loadView('pdf.besoin.fiche', [
            'need' => $need,
            'd' => $data,
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait')->setOption('isPhpEnabled', true);

        return $pdf->download('fiche-besoin-'.$need->reference.'.pdf');
    }

    /** Agrégats d'affichage (lecture seule) pour le rendu PDF. */
    private function buildSheet(Need $need): array
    {
        // Répartition PAP / hors-PAP dérivée de l'imputation effective des lignes.
        $papAmount = 0.0;
        $horsPapAmount = 0.0;
        foreach ($need->lines as $line) {
            $budgetLine = $line->budgetLine ?? $need->budgetLine;
            if ($budgetLine?->pap_item_id) {
                $papAmount += (float) $line->estimated_amount;
            } else {
                $horsPapAmount += (float) $line->estimated_amount;
            }
        }

        $rbm = $need->papItem?->rbmNode;
        $status = NeedStatus::tryFrom((string) $need->status);
        $currency = $need->currency?->code === 'XAF' ? 'FCFA' : ($need->currency?->code ?? 'FCFA');

        $history = StatusHistory::query()
            ->where('entity_type', 'Need')
            ->where('entity_id', $need->id)
            ->with('changedByUser')
            ->orderBy('changed_at')
            ->get()
            ->map(fn (StatusHistory $h, int $i) => [
                'n' => $i + 1,
                'from' => $h->old_status ?? '—',
                'to' => $h->new_status,
                'actor' => $h->changedByUser?->display_name ?? '—',
                'date' => Format::dateHeureFr($h->changed_at),
                'reason' => $h->reason ?: '—',
            ])->all();

        $documents = DocumentLink::query()
            ->where('entity_type', 'Need')
            ->where('entity_id', $need->id)
            ->with(['document.documentType', 'document.versions'])
            ->get()
            ->map(function ($link) {
                $v = $link->document?->versions->first();

                return [
                    'name' => $v?->original_name ?? $link->document?->title ?? 'Document',
                    'category' => $link->document?->documentType?->label ?? $link->relation_type,
                    'version' => 'v'.($link->document?->current_version_no ?? 1),
                    'size' => $v?->size_bytes ? Format::fileSize($v->size_bytes) : '—',
                    'date' => $v?->uploaded_at ? Format::dateHeureFr($v->uploaded_at) : '—',
                ];
            })->all();

        $empreinte = 'CEEAC-GESBUDEP-'.$need->reference.'-'.strtoupper(substr(sha1($need->id), 0, 6));

        return [
            'statut_label' => $status?->label() ?? $need->status,
            'imputation' => $this->imputationChain($need->budgetLine?->economicItem),
            'source' => $need->budgetLine?->fundingSource?->label ?? '—',
            'pap_alignment' => $need->papAlignment()?->label() ?? '—',
            'pap_activite' => $rbm ? trim(($rbm->code ? $rbm->code.' - ' : '').$rbm->label) : '—',
            'pap_resultat' => $rbm?->parent ? trim(($rbm->parent->code ? $rbm->parent->code.' - ' : '').$rbm->parent->label) : '—',
            'indicators' => $rbm?->indicators->map(fn ($ind) => trim(($ind->code ? $ind->code.' - ' : '').$ind->label))->all() ?? [],
            'fin' => [
                'total' => (float) $need->estimated_amount,
                'pap' => $papAmount,
                'hors_pap' => $horsPapAmount,
            ],
            'currency' => $currency,
            'montant_lettres' => Format::enLettres((float) $need->estimated_amount, $currency),
            'history' => $history,
            'documents' => $documents,
            'empreinte' => $empreinte,
            'qr' => Qr::dataUri($empreinte.'|'.Format::money($need->estimated_amount).' '.$currency),
        ];
    }

    /** Remonte la chaîne d'imputation nomenclature (leaf → racine), indexée par niveau. */
    private function imputationChain(?NomenclatureItem $item): array
    {
        $labels = [1 => 'Chapitre', 2 => 'Article', 3 => 'Paragraphe', 4 => 'Ligne budgétaire'];
        $chain = [];
        $guard = 0;
        while ($item && $guard++ < 6) {
            $chain[$item->level_no] = trim(($item->code ? $item->code.' - ' : '').$item->label);
            $item = $item->parent;
        }

        return collect($labels)->map(fn ($label, $lvl) => ['label' => $label, 'value' => $chain[$lvl] ?? '—'])->values()->all();
    }
}
