<?php

namespace App\Services\Monitoring;

use App\Models\Commitment;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\Payment;
use App\Models\PaymentOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Module « Suivi » — Lot 3. Analyse des DÉLAIS de traitement (§8) : durées moyennes par étape et délai
 * total de la chaîne, plus le repérage des dossiers en dépassement. Les durées sont calculées côté
 * serveur à partir des horodatages de statut déjà présents sur les modèles (aucune donnée dupliquée).
 * Calcul en PHP (et non en SQL) pour rester portable entre PostgreSQL (prod) et SQLite (tests).
 */
class DelayMonitoringService
{
    /**
     * Délais moyens (en jours) par étape et pour la chaîne complète.
     *
     * @return array<string, array{label: string, avg_days: float|null, count: int}>
     */
    public function averageDelays(?string $exerciseId = null): array
    {
        return [
            'need_validation' => $this->average(Need::query()->when($exerciseId, fn ($q) => $q->where('exercise_id', $exerciseId)), 'submitted_at', 'approved_at', 'Validation du besoin'),
            'commitment' => $this->average(Commitment::query()->when($exerciseId, fn ($q) => $q->where('exercise_id', $exerciseId)), 'submitted_at', 'engaged_at', 'Engagement'),
            'liquidation' => $this->average(Liquidation::query()->when($exerciseId, fn ($q) => $q->where('exercise_id', $exerciseId)), 'submitted_at', 'validated_at', 'Liquidation'),
            'ordonnancement' => $this->average(PaymentOrder::query()->when($exerciseId, fn ($q) => $q->where('exercise_id', $exerciseId)), 'submitted_at', 'signed_at', 'Ordonnancement'),
            'payment' => $this->average(Payment::query()->when($exerciseId, fn ($q) => $q->where('exercise_id', $exerciseId)), 'submitted_at', 'executed_at', 'Paiement'),
            'chain_total' => $this->chainTotal($exerciseId),
        ];
    }

    /**
     * Dossiers en dépassement : nombre d'éléments par étape restés au-delà du seuil (jours) sans passer
     * à l'étape/statut suivant (§8.2).
     *
     * @return array<string, int>
     */
    public function overdue(int $thresholdDays = 30): array
    {
        $limit = now()->subDays($thresholdDays);

        return [
            'needs_pending' => Need::query()->whereNotNull('submitted_at')->whereNull('approved_at')->where('submitted_at', '<=', $limit)->count(),
            'commitments_pending' => Commitment::query()->whereNotNull('submitted_at')->whereNull('engaged_at')->where('submitted_at', '<=', $limit)->count(),
            'liquidations_pending' => Liquidation::query()->whereNotNull('submitted_at')->whereNull('validated_at')->where('submitted_at', '<=', $limit)->count(),
            'orders_pending' => PaymentOrder::query()->whereNotNull('submitted_at')->whereNull('signed_at')->where('submitted_at', '<=', $limit)->count(),
            'payments_pending' => Payment::query()->whereNotNull('submitted_at')->whereNull('executed_at')->where('submitted_at', '<=', $limit)->count(),
        ];
    }

    /**
     * @param  Builder<Model>  $query
     * @return array{label: string, avg_days: float|null, count: int}
     */
    private function average($query, string $from, string $to, string $label): array
    {
        $rows = $query->whereNotNull($from)->whereNotNull($to)->get([$from, $to]);
        $days = $rows
            ->map(fn ($r) => Carbon::parse($r->{$from})->diffInDays(Carbon::parse($r->{$to})))
            ->filter(fn ($d) => $d >= 0);

        return [
            'label' => $label,
            'avg_days' => $days->isNotEmpty() ? round($days->avg(), 1) : null,
            'count' => $days->count(),
        ];
    }

    /** @return array{label: string, avg_days: float|null, count: int} */
    private function chainTotal(?string $exerciseId): array
    {
        $payments = Payment::query()
            ->when($exerciseId, fn ($q) => $q->where('exercise_id', $exerciseId))
            ->whereNotNull('executed_at')
            ->with('need:id,created_at')
            ->get();

        $days = $payments
            ->filter(fn ($p) => $p->need?->created_at)
            ->map(fn ($p) => Carbon::parse($p->need->created_at)->diffInDays(Carbon::parse($p->executed_at)))
            ->filter(fn ($d) => $d >= 0);

        return [
            'label' => 'Délai total de la chaîne',
            'avg_days' => $days->isNotEmpty() ? round($days->avg(), 1) : null,
            'count' => $days->count(),
        ];
    }
}
