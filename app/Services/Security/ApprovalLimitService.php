<?php

namespace App\Services\Security;

use App\Models\ApprovalLimit;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Moteur des PLAFONDS D'AUTORISATION (Lot 4, §28). Résout, pour une personne et une opération, la bande
 * de compétence issue de ses rôles / postes / affectations / structure, et vérifie qu'un montant reste
 * dans le plafond. En cas de dépassement, l'ESCALADE désigne l'autorité compétente (soit celle inscrite
 * sur le plafond gouvernant, soit la plus petite autorité dont la bande couvre le montant).
 *
 * Principe non bloquant par défaut : si AUCUN plafond n'est configuré pour la personne et l'opération, il
 * n'y a pas de restriction (les habilitations/permissions existantes ont déjà autorisé l'acte). Les
 * plafonds ne restreignent que là où ils sont explicitement définis.
 */
class ApprovalLimitService
{
    /**
     * Plafonds actifs applicables à $user pour $operation, compte tenu de la source de financement, de la
     * devise et de la date.
     *
     * @param  array{funding_source_id?:string|null, day?:string|null, currency?:string|null}  $opts
     * @return Collection<int, ApprovalLimit>
     */
    public function applicableLimits(User $user, string $operation, array $opts = []): Collection
    {
        $day = $opts['day'] ?? now()->toDateString();
        $currency = $opts['currency'] ?? 'XAF';
        $fundingSourceId = $opts['funding_source_id'] ?? null;

        $roleNames = $user->getRoleNames()->all();
        $positionCodes = $this->userPositionCodes($user);
        $orgCodes = $this->userOrganizationCodesWithAncestors($user);
        $userId = (string) $user->id;

        return ApprovalLimit::query()
            ->activeOn($day)
            ->whereIn('operation', [$operation, 'any'])
            ->where('currency', $currency)
            ->where(function ($q) use ($fundingSourceId) {
                $q->whereNull('funding_source_id');
                if ($fundingSourceId !== null) {
                    $q->orWhere('funding_source_id', $fundingSourceId);
                }
            })
            ->get()
            ->filter(function (ApprovalLimit $limit) use ($roleNames, $positionCodes, $orgCodes, $userId) {
                return match ($limit->subject_kind) {
                    'user' => $limit->subject_ref === $userId,
                    'role' => in_array($limit->subject_ref, $roleNames, true),
                    'position' => in_array($limit->subject_ref, $positionCodes, true),
                    'organization_unit' => in_array($limit->subject_ref, $orgCodes, true),
                    default => false,
                };
            })
            ->values();
    }

    /**
     * Plafond effectif (montant maximum autorisable) de $user pour $operation. null = illimité (soit un
     * plafond applicable est illimité, soit aucun plafond n'est configuré).
     *
     * @param  array{funding_source_id?:string|null, day?:string|null, currency?:string|null}  $opts
     */
    public function ceilingFor(User $user, string $operation, array $opts = []): ?float
    {
        $limits = $this->applicableLimits($user, $operation, $opts);
        if ($limits->isEmpty()) {
            return null; // aucune restriction configurée
        }
        if ($limits->contains(fn (ApprovalLimit $l) => $l->max_amount === null)) {
            return null; // un plafond illimité couvre la personne
        }

        return (float) $limits->max(fn (ApprovalLimit $l) => (float) $l->max_amount);
    }

    /**
     * Le plafond GOUVERNANT (le plus permissif) de $user pour $operation : celui dont dépendent la limite
     * effective et l'escalade. Un plafond illimité l'emporte.
     *
     * @param  array{funding_source_id?:string|null, day?:string|null, currency?:string|null}  $opts
     */
    public function governingLimit(User $user, string $operation, array $opts = []): ?ApprovalLimit
    {
        $limits = $this->applicableLimits($user, $operation, $opts);
        if ($limits->isEmpty()) {
            return null;
        }

        $unlimited = $limits->first(fn (ApprovalLimit $l) => $l->max_amount === null);
        if ($unlimited) {
            return $unlimited;
        }

        return $limits->sortByDesc(fn (ApprovalLimit $l) => (float) $l->max_amount)->first();
    }

    /**
     * $user est-il autorisé à traiter ce montant pour cette opération ? (montant ≤ plafond effectif ou
     * plafond illimité / absent).
     *
     * @param  array{funding_source_id?:string|null, day?:string|null, currency?:string|null}  $opts
     */
    public function allows(User $user, string $operation, float $amount, array $opts = []): bool
    {
        $ceiling = $this->ceilingFor($user, $operation, $opts);

        return $ceiling === null || $amount <= $ceiling + 0.0001;
    }

    /**
     * Vérifie le plafond ; lève une ValidationException nommant l'autorité d'escalade si le montant
     * dépasse le plafond de la personne. C'est le point d'application « escalade automatique ».
     *
     * @param  array{funding_source_id?:string|null, day?:string|null, currency?:string|null}  $opts
     */
    public function assertWithinLimit(User $user, string $operation, float $amount, array $opts = []): void
    {
        if ($this->allows($user, $operation, $amount, $opts)) {
            return;
        }

        $ceiling = $this->ceilingFor($user, $operation, $opts);
        $target = $this->escalationTargetFor($user, $operation, $amount, $opts);
        $who = $target
            ? ' Autorité compétente : '.$target['label'].'.'
            : ' Aucune autorité compétente n\'est définie pour ce montant.';

        throw ValidationException::withMessages([
            'approval_limit' => sprintf(
                'Plafond dépassé : le montant %s dépasse le plafond autorisé (%s).%s',
                number_format($amount, 0, ',', ' '),
                $ceiling === null ? 'illimité' : number_format($ceiling, 0, ',', ' '),
                $who,
            ),
        ]);
    }

    /**
     * Cible d'escalade pour un dépassement : l'autorité inscrite sur le plafond gouvernant de la personne,
     * ou, à défaut, la plus PETITE autorité dont la bande de compétence couvre le montant.
     *
     * @param  array{funding_source_id?:string|null, day?:string|null, currency?:string|null}  $opts
     * @return array{kind:string, ref:string, label:string}|null
     */
    public function escalationTargetFor(User $user, string $operation, float $amount, array $opts = []): ?array
    {
        $governing = $this->governingLimit($user, $operation, $opts);
        if ($governing && $governing->escalation_subject_kind && $governing->escalation_subject_ref) {
            return [
                'kind' => $governing->escalation_subject_kind,
                'ref' => $governing->escalation_subject_ref,
                'label' => $governing->escalation_subject_kind.' : '.$governing->escalation_subject_ref,
            ];
        }

        $competent = $this->competentSubjects($operation, $amount, $opts);

        return $competent[0] ?? null;
    }

    /**
     * Sujets (rôle/poste/personne/structure) dont la bande de compétence [min, max] couvre le montant,
     * indépendamment de $user — c.-à-d. les autorités habilitées à autoriser ce montant. Ordonnés du plus
     * petit plafond au plus grand (l'autorité minimale compétente d'abord).
     *
     * @param  array{funding_source_id?:string|null, day?:string|null, currency?:string|null}  $opts
     * @return array<int, array{kind:string, ref:string, label:string, max:float|null}>
     */
    public function competentSubjects(string $operation, float $amount, array $opts = []): array
    {
        $day = $opts['day'] ?? now()->toDateString();
        $currency = $opts['currency'] ?? 'XAF';
        $fundingSourceId = $opts['funding_source_id'] ?? null;

        return ApprovalLimit::query()
            ->activeOn($day)
            ->whereIn('operation', [$operation, 'any'])
            ->where('currency', $currency)
            ->where(function ($q) use ($fundingSourceId) {
                $q->whereNull('funding_source_id');
                if ($fundingSourceId !== null) {
                    $q->orWhere('funding_source_id', $fundingSourceId);
                }
            })
            ->get()
            ->filter(fn (ApprovalLimit $l) => (float) $l->min_amount <= $amount + 0.0001
                && ($l->max_amount === null || (float) $l->max_amount + 0.0001 >= $amount))
            ->sortBy(fn (ApprovalLimit $l) => $l->max_amount === null ? INF : (float) $l->max_amount)
            ->map(fn (ApprovalLimit $l) => [
                'kind' => $l->subject_kind,
                'ref' => $l->subject_ref,
                'label' => $l->subject_kind.' : '.$l->subject_ref,
                'max' => $l->max_amount === null ? null : (float) $l->max_amount,
            ])
            ->values()
            ->all();
    }

    /** Codes des postes des affectations actives de la personne. @return array<int, string> */
    private function userPositionCodes(User $user): array
    {
        return $user->assignments()
            ->where('status', 'active')
            ->with('position:id,code')
            ->get()
            ->map(fn ($a) => $a->position?->code)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Codes des structures des affectations actives ET de tous leurs parents (une structure porteuse d'un
     * plafond couvre ses services subordonnés). @return array<int, string>
     */
    private function userOrganizationCodesWithAncestors(User $user): array
    {
        $unitIds = $user->assignments()->where('status', 'active')->pluck('organization_unit_id')->all();
        if (! $unitIds) {
            return [];
        }

        $codes = [];
        foreach ($unitIds as $unitId) {
            $current = OrganizationUnit::query()->find($unitId);
            $guard = 0;
            while ($current && $guard++ < 50) {
                $codes[$current->code] = true;
                $current = $current->parent_id ? OrganizationUnit::query()->find($current->parent_id) : null;
            }
        }

        return array_keys($codes);
    }
}
