<?php

namespace App\Services\Expenditure;

use App\Models\GoodsReceiptLine;
use App\Models\Liquidation;

/**
 * Rapprochement engagement – contrat – réception – facture – liquidation (Lot 6). Compare, en lecture
 * seule, les montants clés de la chaîne pour faire ressortir les écarts (engagement vs liquidé, facturé
 * vs liquidé, reçu accepté vs liquidé) et objectiver le contrôle de régularité.
 */
class LiquidationReconciliationService
{
    /**
     * @return array{engaged: float, invoiced: float, received: float, liquidated_cumul: float, liquidation_net: float, remaining: float, ecart_engagement: float, ecart_facture: float, rows: array<int, array{label: string, value: float}>}
     */
    public function reconcile(Liquidation $liquidation, LiquidationService $liquidations): array
    {
        $liquidation->loadMissing('commitment', 'supplierInvoice');
        $commitment = $liquidation->commitment;

        $engaged = $commitment ? $commitment->netEngagedAmount() : 0.0;
        $liquidatedCumul = $commitment
            ? (float) $commitment->liquidations()->whereNotIn('status', ['rejected', 'cancelled', 'rectified'])->sum('net_amount')
            : (float) $liquidation->net_amount;
        $remaining = $commitment ? $liquidations->remainingToLiquidate($commitment) : 0.0;

        $invoiced = (float) ($liquidation->supplierInvoice?->amount_ttc ?? $liquidation->gross_amount);

        // Montant reçu accepté = Σ(quantités acceptées × prix unitaire) des réceptions de l'engagement.
        $received = $commitment
            ? (float) GoodsReceiptLine::query()
                ->whereHas('goodsReceipt', fn ($q) => $q->where('commitment_id', $commitment->id))
                ->selectRaw('COALESCE(SUM(accepted_qty * unit_price), 0) as total')
                ->value('total')
            : 0.0;

        $net = (float) $liquidation->net_amount;

        return [
            'engaged' => $engaged,
            'invoiced' => $invoiced,
            'received' => $received,
            'liquidated_cumul' => $liquidatedCumul,
            'liquidation_net' => $net,
            'remaining' => $remaining,
            'ecart_engagement' => round($engaged - $liquidatedCumul, 4),
            'ecart_facture' => round($invoiced - $net, 4),
            'rows' => [
                ['label' => 'Montant engagé (net)', 'value' => $engaged],
                ['label' => 'Montant facturé (TTC)', 'value' => $invoiced],
                ['label' => 'Montant reçu accepté', 'value' => $received],
                ['label' => 'Cumul liquidé', 'value' => $liquidatedCumul],
                ['label' => 'Cette liquidation (net)', 'value' => $net],
                ['label' => 'Reste à liquider', 'value' => $remaining],
            ],
        ];
    }
}
