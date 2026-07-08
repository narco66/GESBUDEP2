<?php

namespace App\Services\Expenditure;

use App\Models\OrdonnateurDelegation;
use App\Models\OrganizationUnit;
use App\Models\PaymentOrder;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Résolution et contrôle du référentiel de délégations d'ordonnateur à la signature d'un mandat.
 * Un mandat ne peut être signé que s'il existe une délégation ACTIVE couvrant, à la date de
 * signature : le signataire (délégataire ou suppléant), le montant (≤ plafond) et le périmètre
 * (structure du besoin d'origine incluse dans les structures couvertes). Aucune règle codée en dur.
 */
class OrdonnateurDelegationService
{
    /**
     * Renvoie la délégation qui couvre la signature du mandat, sinon lève une ValidationException
     * précisant l'obstacle (délégation absente / plafond dépassé / hors périmètre / échue).
     */
    public function resolveForSignature(string $signatoryId, PaymentOrder $order, ?CarbonInterface $date = null): OrdonnateurDelegation
    {
        $day = ($date ?? now())->toDateString();
        $amount = (float) $order->net_amount;
        $orgId = $this->orderOrganizationUnitId($order);

        // Délégations actives à la date, dont le signataire est délégataire ou suppléant.
        $active = OrdonnateurDelegation::query()
            ->activeOn($day)
            ->where(fn ($q) => $q->where('user_id', $signatoryId)->orWhere('deputy_user_id', $signatoryId))
            ->orderByDesc('valid_from')
            ->get();

        if ($active->isEmpty()) {
            throw ValidationException::withMessages([
                'delegation' => 'Signature impossible : aucune délégation d\'ordonnateur active à cette date pour le signataire.',
            ]);
        }

        $withCeiling = $active->filter(fn (OrdonnateurDelegation $d) => $d->ceiling_amount === null || (float) $d->ceiling_amount + 0.0001 >= $amount);
        if ($withCeiling->isEmpty()) {
            throw ValidationException::withMessages([
                'delegation' => 'Signature impossible : le montant du mandat dépasse le plafond de délégation du signataire.',
            ]);
        }

        $covering = $withCeiling->first(fn (OrdonnateurDelegation $d) => $this->perimeterCovers($d, $orgId));
        if (! $covering) {
            throw ValidationException::withMessages([
                'delegation' => 'Signature impossible : la structure de la dépense n\'est pas couverte par la délégation du signataire.',
            ]);
        }

        return $covering;
    }

    /**
     * Anomalies (non bloquantes) pour l'écran : indique si une délégation couvrira la signature.
     *
     * @return array<int, string>
     */
    public function issues(string $signatoryId, PaymentOrder $order, ?CarbonInterface $date = null): array
    {
        try {
            $this->resolveForSignature($signatoryId, $order, $date);

            return [];
        } catch (ValidationException $e) {
            return array_values($e->errors()['delegation'] ?? ['Délégation de signature non vérifiée.']);
        }
    }

    /** La délégation couvre-t-elle la structure de la dépense (null = périmètre global) ? */
    public function perimeterCovers(OrdonnateurDelegation $delegation, ?string $orgId): bool
    {
        if ($delegation->organization_unit_id === null) {
            return true; // délégation globale
        }
        if ($orgId === null) {
            return false;
        }
        // Couverture par ascendance : la structure de la dépense ou l'un de ses parents est le
        // périmètre délégué (une délégation à une direction couvre ses services subordonnés).
        $current = OrganizationUnit::query()->find($orgId);
        $guard = 0;
        while ($current && $guard++ < 50) {
            if ($current->id === $delegation->organization_unit_id) {
                return true;
            }
            $current = $current->parent_id ? OrganizationUnit::query()->find($current->parent_id) : null;
        }

        return false;
    }

    /** Structure organisationnelle du besoin d'origine de l'ordonnancement (chaîne besoin→…→ordre). */
    public function orderOrganizationUnitId(PaymentOrder $order): ?string
    {
        $order->loadMissing('liquidation.commitment.need');

        return $order->liquidation?->commitment?->need?->organization_unit_id
            ?? $order->need?->organization_unit_id;
    }
}
