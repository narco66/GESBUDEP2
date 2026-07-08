<?php

namespace App\Services\Expenditure;

use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\PaymentWithholding;
use App\Support\Format;

/**
 * Calculs côté serveur du paiement (Lot 5) : décomposition brut / retenues / net d'une tranche réglée,
 * retenues suivies séparément (au prorata), montant en toutes lettres et contre-valeur en devise. Aucun
 * montant n'est calculé côté client.
 */
class PaymentCalculationService
{
    /**
     * Décomposition d'un décaissement de montant `amount` (net payé au bénéficiaire), au prorata des
     * retenues portées par l'ordonnancement : brut = net + retenues ; fraction = amount / net ordonnancé.
     *
     * @return array{gross: float, withholdings: float, net: float, in_words: string, exchange_rate: float, counter_value: float}
     */
    public function breakdown(PaymentOrder $order, float $amount, float $exchangeRate = 1.0): array
    {
        $order->loadMissing('withholdings', 'currency');
        $net = (float) $order->net_amount;
        $totalWithholdings = (float) $order->withholdings->sum('amount');
        $fraction = $net > 0 ? $amount / $net : 0.0;

        $withholdings = round($totalWithholdings * $fraction, 4);
        $gross = round($amount + $withholdings, 4);
        $rate = $exchangeRate > 0 ? $exchangeRate : 1.0;
        $devise = $order->currency?->code === 'XAF' ? 'FCFA' : ($order->currency?->code ?? 'FCFA');

        return [
            'gross' => $gross,
            'withholdings' => $withholdings,
            'net' => round($amount, 4),
            'in_words' => Format::enLettres($amount, $devise),
            'exchange_rate' => $rate,
            'counter_value' => round($amount * $rate, 4),
        ];
    }

    /**
     * Génère les lignes de retenues/reversements du paiement à partir de celles de l'ordonnancement, au
     * PRORATA de la tranche réglée. Chaque ligne conserve l'organisme de reversement, le compte et le
     * statut « pending » — retenues suivies séparément, liées au paiement.
     */
    public function generateWithholdings(Payment $payment, PaymentOrder $order): void
    {
        $order->loadMissing('withholdings');
        $net = (float) $order->net_amount;
        $fraction = $net > 0 ? (float) $payment->amount / $net : 0.0;

        foreach ($order->withholdings as $w) {
            if ((float) $w->amount <= 0.0001) {
                continue;
            }
            PaymentWithholding::query()->create([
                'payment_id' => $payment->id,
                'code' => $w->code,
                'label' => $w->label,
                'base' => (float) $w->base,
                'rate' => (float) $w->rate,
                'amount' => round((float) $w->amount * $fraction, 4),
                'reversal_beneficiary' => $w->reversal_beneficiary,
                'account_code' => $w->account_code,
                'due_date' => $w->due_date,
                'reversal_status' => 'pending',
            ]);
        }
    }

    /**
     * Applique la décomposition serveur au paiement (brut/retenues/taux/contre-valeur) et génère les
     * lignes de retenues. Appelé à la création du dossier (prepare) et par le chemin legacy (execute).
     */
    public function apply(Payment $payment, PaymentOrder $order, float $exchangeRate = 1.0): void
    {
        $b = $this->breakdown($order, (float) $payment->amount, $exchangeRate);
        $payment->update([
            'gross_amount' => $b['gross'],
            'withholdings_amount' => $b['withholdings'],
            'exchange_rate' => $b['exchange_rate'],
            'counter_value_amount' => $b['counter_value'],
        ]);
        $this->generateWithholdings($payment, $order);
    }
}
