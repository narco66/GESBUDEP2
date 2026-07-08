<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Agrégats d'affichage (LECTURE SEULE) pour les listes de la chaîne de la dépense.
 * Ne contient aucune règle de gestion — uniquement des comptages/sommes pour les
 * cartes d'indicateurs et le graphique de répartition par statut.
 */
class ChainStats
{
    /**
     * @param  Builder  $base  Requête déjà scoppée (exercice, périmètre org…), sans pagination.
     * @param  array<int, string>  $ok  Statuts « validés / finalisés »
     * @param  array<int, string>  $pending  Statuts « en cours / en attente »
     * @param  array<int, string>  $rejected  Statuts « rejetés / annulés »
     * @return array{total:int, ok:int, pending:int, rejected:int, amount:float, rate:float, dist:array<string,int>}
     */
    public static function compute(Builder $base, string $amountCol, array $ok, array $pending, array $rejected): array
    {
        $byStatus = (clone $base)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $total = (int) $byStatus->sum();
        $sum = fn (array $st) => collect($st)->sum(fn ($s) => (int) ($byStatus[$s] ?? 0));

        $okCount = $sum($ok);

        return [
            'total' => $total,
            'ok' => $okCount,
            'pending' => $sum($pending),
            'rejected' => $sum($rejected),
            'amount' => (float) (clone $base)->sum($amountCol),
            'rate' => $total > 0 ? round(($okCount / $total) * 100, 1) : 0.0,
            'dist' => $byStatus->map(fn ($c) => (int) $c)->toArray(),
        ];
    }

    /** Libellés FR des statuts (pour le graphique de répartition). */
    public static function labels(): array
    {
        return [
            'draft' => 'Brouillon', 'submitted' => 'Soumis', 'in_review' => 'En examen',
            'in_control' => 'En contrôle', 'arbitrated' => 'Arbitré', 'reserved' => 'Réservé',
            'approved' => 'Validé', 'validated' => 'Validé', 'vised' => 'Visé', 'liquidated' => 'Liquidé',
            'ordered' => 'Ordonnancé', 'issued' => 'Émis', 'transmitted' => 'Transmis',
            'mandated' => 'Mandaté', 'paid' => 'Payé', 'executed' => 'Exécuté', 'reconciled' => 'Rapproché',
            'service_done' => 'Service fait', 'rejected' => 'Rejeté', 'returned' => 'Retourné',
            'cancelled' => 'Annulé', 'transformed' => 'Transformé', 'pending' => 'En attente',
        ];
    }

    /** Transforme une distribution status=>count en jeu {labels, data} pour x-chart. */
    public static function chart(array $dist): array
    {
        $labels = static::labels();

        return [
            'labels' => collect($dist)->keys()->map(fn ($s) => $labels[$s] ?? ucfirst($s))->values()->all(),
            'data' => array_values($dist),
        ];
    }
}
