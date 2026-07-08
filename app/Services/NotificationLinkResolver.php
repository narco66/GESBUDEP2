<?php

namespace App\Services;

use App\Models\Anomaly;
use App\Models\Commitment;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\ThirdParty;
use Illuminate\Database\Eloquent\Model;

/**
 * Construit l'URL de consultation d'un enregistrement à partir des métadonnées
 * stockées dans une notification (entity_type, entity_id, reference, code…).
 */
class NotificationLinkResolver
{
    /** @param  array<string, mixed>  $data */
    public function resolve(array $data): ?string
    {
        $entityType = isset($data['entity_type']) ? (string) $data['entity_type'] : null;

        if (! empty($data['entity_id'])) {
            $url = $this->routeForEntity($entityType, (string) $data['entity_id']);
            if ($url) {
                return $url;
            }
        }

        if (! empty($data['reference'])) {
            $url = $this->routeByReference($entityType, (string) $data['reference']);
            if ($url) {
                return $url;
            }
        }

        if (! empty($data['code'])) {
            $url = $this->routeByCode($entityType, (string) $data['code']);
            if ($url) {
                return $url;
            }
        }

        return $this->routeForList($entityType, $data);
    }

    private function routeForEntity(?string $type, string $id): ?string
    {
        return match ($type) {
            'Need' => $this->safeRoute('depense.besoins.show', $id),
            'Commitment' => $this->safeRoute('depense.engagements.show', $id),
            'Liquidation' => $this->safeRoute('depense.liquidations.show', $id),
            'PaymentOrder' => $this->safeRoute('depense.ordonnancements.show', $id),
            'Payment' => $this->safeRoute('depense.paiements.show', $id),
            'ThirdParty' => $this->safeRoute('referentiels.tiers.show', $id),
            default => null,
        };
    }

    private function routeByReference(?string $type, string $reference): ?string
    {
        $model = match ($type) {
            'Need' => Need::query()->where('reference', $reference)->first(),
            'Commitment' => Commitment::query()->where('reference', $reference)->first(),
            'Liquidation' => Liquidation::query()->where('reference', $reference)->first(),
            'PaymentOrder' => PaymentOrder::query()->where('reference', $reference)->first(),
            'Payment' => Payment::query()->where('reference', $reference)->first(),
            'Anomaly' => Anomaly::query()->where('reference', $reference)->first(),
            default => null,
        };

        if ($model instanceof Model) {
            return $this->routeForEntity($type, $model->getKey());
        }

        return null;
    }

    private function routeByCode(?string $type, string $code): ?string
    {
        if ($type !== 'ThirdParty') {
            return null;
        }

        $thirdParty = ThirdParty::query()->where('code', $code)->first();

        return $thirdParty
            ? $this->safeRoute('referentiels.tiers.show', $thirdParty->getKey())
            : null;
    }

    /** @param  array<string, mixed>  $data */
    private function routeForList(?string $type, array $data): ?string
    {
        return match ($type) {
            'Need' => $this->safeRoute('depense.besoins'),
            'Commitment' => $this->safeRoute('depense.engagements'),
            'Liquidation' => $this->safeRoute('depense.liquidations'),
            'PaymentOrder' => $this->safeRoute('depense.bordereaux'),
            'Payment' => $this->safeRoute('depense.paiements'),
            'Anomaly', 'Monitoring' => $this->safeRoute('suivi.anomalies'),
            'ThirdParty', 'ThirdPartyDocument' => $this->safeRoute('referentiels.tiers'),
            'Delegation' => $this->safeRoute('administration.delegations'),
            default => null,
        };
    }

    private function safeRoute(string $name, mixed $parameters = []): ?string
    {
        if (! app('router')->has($name)) {
            return null;
        }

        try {
            return route($name, $parameters);
        } catch (\Throwable) {
            return null;
        }
    }
}
