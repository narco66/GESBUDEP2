<?php

namespace App\Services\Monitoring;

use App\Enums\AnomalyStatus;
use App\Models\Anomaly;
use App\Models\Commitment;
use App\Models\DocumentLink;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\Payment;
use App\Models\PaymentOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Module « Suivi » — Lot 2. Reconstruit, pour un DOSSIER (raciné sur une expression de besoin), la
 * CHRONOLOGIE complète de la chaîne de la dépense (§5.6) : besoin → engagement → liquidation →
 * ordonnancement → paiement. Aucune donnée dupliquée : tout est recalculé/agrégé depuis les modèles
 * sources. Pour chaque étape, on expose date, acteur, statut, montant, durée (vs étape parente),
 * pièces (GED) et anomalies rattachées, plus un lien de drill-down vers l'écran d'origine.
 */
class ExpenditureChainMonitoringService
{
    /**
     * Chronologie à plat (ordre chaîne, avec profondeur pour l'indentation) d'un dossier.
     *
     * @return array<int, array<string, mixed>>
     */
    public function dossierTimeline(Need $need): array
    {
        $need->loadMissing([
            'requester', 'validatedBy',
            'commitments.manager', 'commitments.validatedBy',
            'commitments.liquidations.manager', 'commitments.liquidations.validatedBy', 'commitments.liquidations.certifiedBy',
            'commitments.liquidations.paymentOrders.manager', 'commitments.liquidations.paymentOrders.ordonnateur', 'commitments.liquidations.paymentOrders.signedBy',
            'commitments.liquidations.paymentOrders.payments.manager',
        ]);

        $steps = [$this->step($need, 'need', 'Expression de besoin', 0, null)];
        $needDate = $this->dateOf($need, 'need');

        foreach ($need->commitments as $commitment) {
            $steps[] = $this->step($commitment, 'commitment', 'Engagement', 1, $needDate);
            $commitmentDate = $this->dateOf($commitment, 'commitment');

            foreach ($commitment->liquidations as $liquidation) {
                $steps[] = $this->step($liquidation, 'liquidation', 'Liquidation', 2, $commitmentDate);
                $liquidationDate = $this->dateOf($liquidation, 'liquidation');

                foreach ($liquidation->paymentOrders as $order) {
                    $steps[] = $this->step($order, 'payment_order', 'Ordonnancement', 3, $liquidationDate);
                    $orderDate = $this->dateOf($order, 'payment_order');

                    foreach ($order->payments as $payment) {
                        $steps[] = $this->step($payment, 'payment', 'Paiement', 4, $orderDate);
                    }
                }
            }
        }

        return $steps;
    }

    /**
     * Synthèse d'avancement d'un dossier : nombre d'étapes atteintes, montants clés et anomalies
     * ouvertes, pour l'écran liste (bandeau) et la fiche.
     *
     * @return array<string, mixed>
     */
    public function dossierSummary(Need $need): array
    {
        $timeline = $this->dossierTimeline($need);
        $reached = collect($timeline)->pluck('key')->unique();

        return [
            'steps_reached' => $reached->count(),
            'has_payment' => $reached->contains('payment'),
            'estimated' => (float) $need->estimated_amount,
            'committed' => (float) $need->commitments->sum('net_amount'),
            'paid' => (float) collect($timeline)->where('key', 'payment')->sum('amount'),
            'anomalies_open' => collect($timeline)->sum('anomalies_count'),
            'last_activity' => collect($timeline)->pluck('date')->filter()->max(),
        ];
    }

    /**
     * Répartition des dossiers/pièces par statut pour chaque étape de la chaîne (§5.1-5.5), pour le
     * suivi « par statut ». Restreint éventuellement par une liste d'unités (périmètre).
     *
     * @param  array<int, string>|null  $organizationUnitIds  null = pas de filtre (global)
     * @return array<string, array<string, int>>
     */
    public function pipelineByStatus(?array $organizationUnitIds = null): array
    {
        return [
            'need' => $this->countByStatus(Need::query(), $organizationUnitIds, 'organization_unit_id'),
            'commitment' => $this->countByStatus(Commitment::query(), $organizationUnitIds, null, 'need'),
            'liquidation' => $this->countByStatus(Liquidation::query(), $organizationUnitIds, null, 'commitment.need'),
            'payment_order' => $this->countByStatus(PaymentOrder::query(), $organizationUnitIds, null, 'liquidation.commitment.need'),
            'payment' => $this->countByStatus(Payment::query(), $organizationUnitIds, null, 'paymentOrder.liquidation.commitment.need'),
        ];
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<int, string>|null  $ids
     * @return array<string, int>
     */
    private function countByStatus($query, ?array $ids, ?string $ownColumn, ?string $relationPath = null): array
    {
        if ($ids !== null) {
            if ($ownColumn) {
                $query->whereIn($ownColumn, $ids);
            } elseif ($relationPath) {
                $query->whereHas($relationPath, fn ($q) => $q->whereIn('organization_unit_id', $ids));
            }
        }

        return $query->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /**
     * Construit une étape de la chronologie pour une entité de la chaîne.
     *
     * @return array<string, mixed>
     */
    private function step(Model $model, string $key, string $label, int $depth, ?Carbon $parentDate): array
    {
        $date = $this->dateOf($model, $key);
        $basename = class_basename($model);

        return [
            'key' => $key,
            'label' => $label,
            'depth' => $depth,
            'reference' => $model->reference,
            'status' => $model->status,
            'status_label' => method_exists($model, 'statusEnum') ? ($model->statusEnum()?->label() ?? $model->status) : $model->status,
            'amount' => $this->amountOf($model, $key),
            'date' => $date,
            'actor' => $this->actorOf($model, $key),
            'duration_days' => ($date && $parentDate) ? $parentDate->diffInDays($date) : null,
            'documents_count' => DocumentLink::query()->where('entity_type', $basename)->where('entity_id', $model->id)->count(),
            'anomalies_count' => Anomaly::query()->where('entity_type', $basename)->where('entity_id', $model->id)->whereIn('status', AnomalyStatus::OPEN)->count(),
            'route' => $this->routeOf($key, $model->id),
            'model_id' => $model->id,
        ];
    }

    private function dateOf(Model $m, string $key): ?Carbon
    {
        $candidates = match ($key) {
            'need' => ['approved_at', 'submitted_at', 'created_at'],
            'commitment' => ['engaged_at', 'approved_at', 'submitted_at', 'commitment_date', 'created_at'],
            'liquidation' => ['validated_at', 'certified_at', 'submitted_at', 'created_at'],
            'payment_order' => ['taken_charge_at', 'signed_at', 'approved_at', 'submitted_at', 'order_date', 'created_at'],
            'payment' => ['executed_at', 'validated_at', 'submitted_at', 'payment_date', 'created_at'],
            default => ['created_at'],
        };

        foreach ($candidates as $col) {
            if ($m->{$col}) {
                return $m->{$col} instanceof Carbon ? $m->{$col} : Carbon::parse($m->{$col});
            }
        }

        return null;
    }

    private function amountOf(Model $m, string $key): float
    {
        return (float) match ($key) {
            'need' => $m->estimated_amount,
            'commitment' => $m->net_amount,
            'liquidation' => $m->net_amount,
            'payment_order' => $m->net_amount ?: $m->ordered_amount,
            'payment' => $m->amount,
            default => 0,
        };
    }

    private function actorOf(Model $m, string $key): ?string
    {
        $user = match ($key) {
            'need' => $m->validatedBy ?? $m->requester,
            'commitment' => $m->validatedBy ?? $m->manager,
            'liquidation' => $m->validatedBy ?? $m->certifiedBy ?? $m->manager,
            'payment_order' => $m->signedBy ?? $m->ordonnateur ?? $m->manager,
            'payment' => $m->manager,
            default => null,
        };

        return $user?->display_name;
    }

    private function routeOf(string $key, string $id): ?array
    {
        return match ($key) {
            'need' => ['depense.besoins.show', $id],
            'commitment' => ['depense.engagements.show', $id],
            'liquidation' => ['depense.liquidations.show', $id],
            'payment_order' => ['depense.ordonnancements.show', $id],
            'payment' => ['depense.paiements.show', $id],
            default => null,
        };
    }
}
