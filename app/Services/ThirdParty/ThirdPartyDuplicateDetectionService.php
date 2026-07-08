<?php

namespace App\Services\ThirdParty;

use App\Models\ThirdParty;
use Illuminate\Support\Collection;

/**
 * Détection des doublons de tiers (Lot 5), fondée sur les identifiants forts et les coordonnées :
 * identité fiscale, registre de commerce, n° fournisseur interne, dénomination normalisée, téléphone,
 * courriel et compte bancaire partagé (IBAN). Renvoie les fiches candidates avec les critères concordants.
 */
class ThirdPartyDuplicateDetectionService
{
    /**
     * Doublons potentiels d'un tiers donné.
     *
     * @return array<int, array{third_party: ThirdParty, reasons: array<int, string>}>
     */
    public function findDuplicates(ThirdParty $tp): array
    {
        $ibans = $tp->bankAccounts()->pluck('iban_or_account')->filter()->all();

        $candidates = ThirdParty::query()
            ->whereKeyNot($tp->id)
            ->where('status', '!=', 'archived')
            ->where(function ($q) use ($tp, $ibans) {
                if ($tp->tax_id) {
                    $q->orWhere('tax_id', $tp->tax_id);
                }
                if ($tp->registration_no) {
                    $q->orWhere('registration_no', $tp->registration_no);
                }
                if ($tp->internal_supplier_no) {
                    $q->orWhere('internal_supplier_no', $tp->internal_supplier_no);
                }
                if ($tp->legal_name) {
                    $q->orWhereRaw('lower(trim(legal_name)) = ?', [$this->normalize($tp->legal_name)]);
                }
                if ($tp->phone) {
                    $q->orWhere('phone', $tp->phone);
                }
                if ($tp->email) {
                    $q->orWhere('email', $tp->email);
                }
                if (! empty($ibans)) {
                    $q->orWhereHas('bankAccounts', fn ($b) => $b->whereIn('iban_or_account', $ibans));
                }
            })
            ->get();

        return $candidates->map(fn (ThirdParty $c) => [
            'third_party' => $c,
            'reasons' => $this->reasons($tp, $c, $ibans),
        ])->all();
    }

    /** Y a-t-il au moins un doublon potentiel pour ce tiers ? */
    public function hasDuplicates(ThirdParty $tp): bool
    {
        return count($this->findDuplicates($tp)) > 0;
    }

    /** Critères concordants entre deux tiers. @return array<int, string> */
    public function reasons(ThirdParty $a, ThirdParty $b, ?array $ibans = null): array
    {
        $reasons = [];
        if ($a->tax_id && $a->tax_id === $b->tax_id) {
            $reasons[] = 'tax_id';
        }
        if ($a->registration_no && $a->registration_no === $b->registration_no) {
            $reasons[] = 'registration_no';
        }
        if ($a->internal_supplier_no && $a->internal_supplier_no === $b->internal_supplier_no) {
            $reasons[] = 'internal_supplier_no';
        }
        if ($a->legal_name && $this->normalize($a->legal_name) === $this->normalize((string) $b->legal_name)) {
            $reasons[] = 'legal_name';
        }
        if ($a->phone && $a->phone === $b->phone) {
            $reasons[] = 'phone';
        }
        if ($a->email && $a->email === $b->email) {
            $reasons[] = 'email';
        }
        $ibans ??= $a->bankAccounts()->pluck('iban_or_account')->filter()->all();
        if (! empty($ibans) && $b->bankAccounts()->whereIn('iban_or_account', $ibans)->exists()) {
            $reasons[] = 'bank_account';
        }

        return $reasons;
    }

    /**
     * Balayage global des doublons potentiels (paires), pour l'état des doublons. Basé sur les
     * identifiants forts (tax_id, registration_no, internal_supplier_no) et l'IBAN partagé.
     *
     * @return Collection<int, array{group: string, value: string, third_parties: array<int, string>}>
     */
    public function scan(): Collection
    {
        $groups = collect();
        foreach (['tax_id', 'registration_no', 'internal_supplier_no'] as $field) {
            ThirdParty::query()
                ->whereNotNull($field)->where($field, '!=', '')
                ->where('status', '!=', 'archived')
                ->selectRaw("$field as value, count(*) as c, group_concat(code) as codes")
                ->groupBy($field)->havingRaw('count(*) > 1')->get()
                ->each(fn ($row) => $groups->push([
                    'group' => $field, 'value' => (string) $row->value,
                    'third_parties' => explode(',', (string) $row->codes),
                ]));
        }

        return $groups;
    }

    private function normalize(string $name): string
    {
        return trim(mb_strtolower(preg_replace('/\s+/', ' ', $name)));
    }
}
