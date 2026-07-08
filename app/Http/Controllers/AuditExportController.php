<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Exercise;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditExportController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        $this->authorize('audit.view');

        $exercise = Exercise::current();
        $filename = 'audit-'.($exercise?->fiscal_year ?? 'all').'-'.now()->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($exercise) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Date', 'Utilisateur', 'Action', 'Entité', 'ID', 'IP', 'Hash']);

            $query = AuditLog::query()->with('user')->orderBy('occurred_at');
            if ($exercise) {
                $query->where('exercise_id', $exercise->id);
            }

            $query->chunk(200, function ($logs) use ($handle) {
                foreach ($logs as $log) {
                    fputcsv($handle, [
                        $log->occurred_at?->format('Y-m-d H:i:s'),
                        $log->user?->email,
                        $log->action,
                        $log->entity_type,
                        $log->entity_id,
                        $log->ip,
                        $log->hash_chain,
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
