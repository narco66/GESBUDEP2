<?php

namespace App\Services\Security;

use App\Models\AuthorizationLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * MOTEUR DE DÉCISION D'ACCÈS composite (Lot 7, §6). Agrège en une seule évaluation toutes les couches
 * d'habilitation construites aux lots précédents :
 *   1. permission EFFECTIVE (propre + déléguée + intérim/suppléance)         — EffectiveAuthorityService
 *   2. INCOMPATIBILITÉ de fonctions (cumul de rôles / signature)             — RoleConflictService
 *   3. séparation des fonctions maker-checker (initiateur ≠ valideur)        — maker_id du contexte
 *   4. PÉRIMÈTRE organisationnel descendant                                  — OrganizationScopeService
 *   5. PÉRIMÈTRES additionnels (source, exercice, projet…)                   — ScopeService
 *   6. PLAFOND d'autorisation (montant/opération) + plafond délégué          — ApprovalLimitService/DelegationService
 * Chaque décision (autorisée/refusée + motif) est JOURNALISÉE dans authorization_logs. `decide()` est non
 * levante (renvoie la décision) ; `assert()` lève une ValidationException en cas de refus.
 */
class AccessDecisionService
{
    public function __construct(
        private readonly EffectiveAuthorityService $authority,
        private readonly RoleConflictService $conflicts,
        private readonly OrganizationScopeService $orgScope,
        private readonly ScopeService $scope,
        private readonly ApprovalLimitService $limits,
        private readonly DelegationService $delegations,
    ) {}

    /**
     * Évalue l'accès de $user à $permission dans un contexte donné.
     *
     * @param  array{organization_unit_id?:string|null, operation?:string|null, amount?:float|int|null, funding_source_id?:string|null, currency?:string|null, day?:string|null, maker_id?:string|null, scopes?:array<string,string>, signature?:bool, entity?:Model|null, log?:bool}  $context
     */
    public function decide(User $user, string $permission, array $context = []): AccessDecision
    {
        $day = $context['day'] ?? now()->toDateString();
        $decision = $this->evaluate($user, $permission, $context, $day);

        if ($context['log'] ?? true) {
            $this->log($user, $permission, $decision, $context);
        }

        return $decision;
    }

    /**
     * Comme decide(), mais lève une ValidationException si l'accès est refusé.
     *
     * @param  array<string, mixed>  $context
     */
    public function assert(User $user, string $permission, array $context = []): void
    {
        $decision = $this->decide($user, $permission, $context);
        if (! $decision->allowed) {
            throw ValidationException::withMessages([
                'access' => $decision->detail ?? 'Accès refusé.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function evaluate(User $user, string $permission, array $context, string $day): AccessDecision
    {
        // 1. Permission effective (propre / déléguée / intérim).
        if (! $this->authority->can($user, $permission, $day)) {
            return AccessDecision::deny('permission', 'Permission insuffisante pour cette action.');
        }

        // 2. Incompatibilité de fonctions (cumul de rôles / signature).
        $conflictContext = ($context['signature'] ?? false) ? 'signature' : 'all';
        $conflicts = $this->conflicts->conflictsAmong($this->authority->effectiveRoles($user, $day), $conflictContext);
        if ($conflicts !== []) {
            [$a, $b] = $conflicts[0];

            return AccessDecision::deny('incompatibility', "Incompatibilité de fonctions : cumul « {$a} » / « {$b} ».");
        }

        // 3. Séparation des fonctions maker-checker.
        if (! empty($context['maker_id']) && $context['maker_id'] === $user->id) {
            return AccessDecision::deny('sod', "Séparation des fonctions : l'initiateur ne peut pas contrôler/valider sa propre opération.");
        }

        // 4. Périmètre organisationnel descendant.
        if (! empty($context['organization_unit_id'])) {
            $ids = $this->orgScope->organizationUnitIdsFor($user);
            if ($ids !== null && ! in_array($context['organization_unit_id'], $ids, true)) {
                return AccessDecision::deny('scope_org', 'Hors périmètre organisationnel de l\'utilisateur.');
            }
        }

        // 5. Périmètres additionnels.
        foreach ($context['scopes'] ?? [] as $type => $value) {
            if (! $this->scope->allows($user, $type, $value === null ? null : (string) $value)) {
                return AccessDecision::deny('scope', "Hors périmètre autorisé ({$type}).");
            }
        }

        // 6. Plafond d'autorisation (montant/opération), y compris plafond délégué.
        $operation = $context['operation'] ?? null;
        $amount = $context['amount'] ?? null;
        if ($operation !== null && $amount !== null) {
            $amount = (float) $amount;
            $opts = [
                'funding_source_id' => $context['funding_source_id'] ?? null,
                'currency' => $context['currency'] ?? 'XAF',
                'day' => $day,
            ];
            $ok = $this->limits->allows($user, $operation, $amount, $opts);
            if (! $ok) {
                $delegated = $this->delegations->delegatedAmountLimit($user, $permission, $day);
                $ok = $delegated !== null && $amount <= $delegated + 0.0001;
            }
            if (! $ok) {
                $target = $this->limits->escalationTargetFor($user, $operation, $amount, $opts);
                $detail = 'Plafond d\'autorisation dépassé pour ce montant.'
                    .($target ? ' Autorité compétente : '.$target['label'].'.' : '');

                return AccessDecision::deny('limit', $detail, $target);
            }
        }

        return AccessDecision::allow();
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(User $user, string $permission, AccessDecision $decision, array $context): void
    {
        $entity = $context['entity'] ?? null;

        AuthorizationLog::query()->create([
            'user_id' => $user->id,
            'permission' => $permission,
            'decision' => $decision->allowed ? 'allowed' : 'denied',
            'reason' => $decision->reason,
            'detail' => $decision->detail,
            'entity_type' => $entity instanceof Model ? class_basename($entity) : null,
            'entity_id' => $entity instanceof Model ? (string) $entity->getKey() : null,
            'operation' => $context['operation'] ?? null,
            'amount' => $context['amount'] ?? null,
            'funding_source_id' => $context['funding_source_id'] ?? null,
            'organization_unit_id' => $context['organization_unit_id'] ?? null,
            'context' => [
                'scopes' => $context['scopes'] ?? null,
                'maker_id' => $context['maker_id'] ?? null,
                'signature' => $context['signature'] ?? false,
            ],
        ]);
    }
}
