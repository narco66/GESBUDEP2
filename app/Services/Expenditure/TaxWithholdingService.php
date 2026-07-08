<?php

namespace App\Services\Expenditure;

use App\Models\WithholdingRate;
use Carbon\CarbonInterface;

/**
 * Résolution des taux (taxes/retenues/pénalités) depuis le référentiel configurable, selon le code
 * et la date de validité. Aucun taux n'est codé en dur dans les calculs.
 */
class TaxWithholdingService
{
    /** Modèle de taux actif pour ce code à cette date (période de validité couvrante), le plus récent. */
    public function rateModel(string $code, ?CarbonInterface $date = null): ?WithholdingRate
    {
        $day = ($date ?? now())->toDateString();

        return WithholdingRate::query()
            ->where('code', $code)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $day)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day))
            ->orderByDesc('effective_from')
            ->first();
    }

    /** Taux (en %) actif pour ce code à cette date, ou 0 si aucun taux applicable. */
    public function rate(string $code, ?CarbonInterface $date = null): float
    {
        return (float) ($this->rateModel($code, $date)?->rate ?? 0.0);
    }
}
