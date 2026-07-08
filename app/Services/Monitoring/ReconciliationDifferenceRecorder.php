<?php

namespace App\Services\Monitoring;

use App\Enums\DifferenceStatus;
use App\Enums\ReconciliationType;
use App\Models\Exercise;
use App\Models\ReconciliationDifference;

/**
 * Module « Rapprochement » — Lot 5. Enregistreur MUTUALISÉ d'écarts de rapprochement, partagé par tous
 * les moteurs (chaîne, bancaire, comptable, budgétaire). Garantit l'idempotence (pas de doublon d'écart
 * ouvert) et la génération de la référence ECR-{année}-{NNNN}. Aucune donnée source dupliquée : seul
 * l'écart (à cycle de vie) est persisté.
 */
class ReconciliationDifferenceRecorder
{
    /**
     * Enregistre (idempotent) un écart. Retourne le tableau de l'écart, ou null si un écart ouvert
     * identique (type + entité gauche + nature) existe déjà, ou si $persist est faux.
     *
     * @return array<string, mixed>|null
     */
    public function record(
        ReconciliationType $type,
        string $kind,
        ?string $leftType,
        ?string $leftId,
        ?string $rightType,
        ?string $rightId,
        float $expected,
        float $observed,
        string $severity,
        string $description,
        ?string $orgUnitId,
        ?Exercise $exercise,
        bool $persist = true
    ): ?array {
        $payload = [
            'reconciliation_type' => $type->value,
            'difference_kind' => $kind,
            'left_type' => $leftType,
            'left_id' => $leftId,
            'right_type' => $rightType,
            'right_id' => $rightId,
            'expected_amount' => $expected,
            'observed_amount' => $observed,
            'difference_amount' => round($expected - $observed, 2),
            'severity' => $severity,
            'description' => $description,
        ];

        if (! $persist) {
            return $payload;
        }

        $exists = ReconciliationDifference::query()
            ->where('reconciliation_type', $type->value)
            ->where('difference_kind', $kind)
            ->where('left_type', $leftType)
            ->where('left_id', $leftId)
            ->whereIn('status', DifferenceStatus::OPEN)
            ->exists();

        if ($exists) {
            return null;
        }

        $year = $exercise?->fiscal_year ?? (int) now()->format('Y');
        ReconciliationDifference::query()->create(array_merge($payload, [
            'reference' => $this->nextReference($year),
            'exercise_id' => $exercise?->id,
            'organization_unit_id' => $orgUnitId,
            'status' => 'detected',
            'detected_at' => now(),
            'detected_by' => auth()->id(),
        ]));

        return $payload;
    }

    /** Référence ECR-{année}-{NNNN} (MAX-based ; ReconciliationDifference n'utilise pas SoftDeletes). */
    private function nextReference(int $year): string
    {
        $last = ReconciliationDifference::query()
            ->where('reference', 'like', "ECR-{$year}-%")
            ->orderByDesc('reference')
            ->value('reference');

        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        return sprintf('ECR-%d-%04d', $year, $next);
    }
}
