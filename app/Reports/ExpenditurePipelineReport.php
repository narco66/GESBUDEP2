<?php

namespace App\Reports;

use App\Models\Commitment;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Reports\Contracts\ReportInterface;

class ExpenditurePipelineReport implements ReportInterface
{
    public function code(): string
    {
        return 'RPT-DEP-01';
    }

    public function title(): string
    {
        return 'Pipeline chaîne de la dépense';
    }

    public function description(): string
    {
        return 'État des dossiers par étape : besoins, engagements, liquidations, ordonnancements, paiements.';
    }

    public function category(): string
    {
        return 'depense';
    }

    public function permission(): string
    {
        return 'reports.view';
    }

    public function generate(Exercise $exercise): array
    {
        $stats = [
            ['Besoins — brouillon', Need::query()->where('exercise_id', $exercise->id)->where('status', 'draft')->count()],
            ['Besoins — en validation', Need::query()->where('exercise_id', $exercise->id)->whereIn('status', ['submitted', 'in_review'])->count()],
            ['Besoins — approuvés', Need::query()->where('exercise_id', $exercise->id)->where('status', 'approved')->count()],
            ['Engagements — réservés', Commitment::query()->where('exercise_id', $exercise->id)->where('status', 'reserved')->count()],
            ['Engagements — visés', Commitment::query()->where('exercise_id', $exercise->id)->whereIn('status', ['approved', 'vised'])->count()],
            ['Liquidations — en attente', Liquidation::query()->where('exercise_id', $exercise->id)->whereIn('status', ['service_done', 'in_control'])->count()],
            ['Liquidations — validées', Liquidation::query()->where('exercise_id', $exercise->id)->where('status', 'validated')->count()],
            ['Ordonnancements — émis', PaymentOrder::query()->where('exercise_id', $exercise->id)->where('status', 'issued')->count()],
            ['Paiements — exécutés', Payment::query()->where('exercise_id', $exercise->id)->whereIn('status', ['executed', 'reconciled'])->count()],
            ['Montant total payé', (float) Payment::query()->where('exercise_id', $exercise->id)->whereIn('status', ['executed', 'reconciled'])->sum('amount')],
        ];

        return [
            'headers' => ['Indicateur', 'Valeur'],
            'rows' => $stats,
            'meta' => [],
        ];
    }
}
