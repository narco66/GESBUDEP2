<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\OrganizationVersion;
use App\Models\UserAssignment;
use App\Services\Security\OrganizationUnitHierarchyService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserAssignmentExportController extends Controller
{
    public function __invoke(OrganizationUnitHierarchyService $hierarchy): StreamedResponse
    {
        $this->authorize('export', UserAssignment::class);

        $exercise = Exercise::current();
        $version = $exercise
            ? OrganizationVersion::query()->where('exercise_id', $exercise->id)->where('status', 'active')->first()
            : null;

        $filename = 'affectations-'.($exercise?->fiscal_year ?? 'all').'-'.now()->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($version, $hierarchy) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Utilisateur', 'Matricule', 'Poste', 'Département', 'Direction', 'Service',
                'Structure code', 'Structure libellé', 'Principale', 'Début', 'Fin', 'Statut',
                'Responsable', 'Motif', 'Rôles',
            ], ';');

            $query = UserAssignment::query()
                ->with(['user.roles', 'position', 'organizationUnit.type', 'supervisor'])
                ->orderByDesc('start_date');

            if ($version) {
                $query->whereHas('organizationUnit', fn ($q) => $q->where('version_id', $version->id));
            }

            $query->chunk(200, function ($rows) use ($handle, $hierarchy) {
                foreach ($rows as $a) {
                    $crumb = $a->organizationUnit
                        ? $hierarchy->breadcrumb($a->organizationUnit)
                        : [];
                    fputcsv($handle, [
                        $a->user?->display_name,
                        $a->user?->username,
                        $a->position?->label,
                        $hierarchy->departmentFromBreadcrumb($crumb)?->label,
                        $hierarchy->intermediateFromBreadcrumb($crumb)?->label,
                        $hierarchy->serviceFromBreadcrumb($crumb)?->label,
                        $a->organizationUnit?->code,
                        $a->organizationUnit?->label,
                        $a->is_primary ? 'Oui' : 'Non',
                        $a->start_date?->format('Y-m-d'),
                        $a->end_date?->format('Y-m-d'),
                        $a->status?->label() ?? $a->status,
                        $a->supervisor?->display_name,
                        $a->reason,
                        $a->user?->roles->pluck('name')->implode(', '),
                    ], ';');
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
