<?php

namespace App\Services\Security;

use App\Models\Delegation;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Gestion des DÉLÉGATIONS DE POUVOIR génériques (Lot 5), enfin applicables. Une délégation transfère à un
 * délégataire, pour une période et un périmètre, tout ou partie des permissions d'un rôle que le délégant
 * détient effectivement, éventuellement plafonnée en montant. Règles : on ne délègue que ce que l'on
 * possède ; une délégation n'est jamais rétroactive ; toute délégation/révocation est journalisée. Le
 * changement de titulaire ne supprime rien (statut « revoked », historique préservé).
 */
class DelegationService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Octroie une délégation. $roleName = rôle porté ; opts.permissions = sous-ensemble délégué (défaut :
     * toutes les permissions du rôle). Lève une ValidationException si le délégant ne détient pas ce qu'il
     * délègue, ou si la prise d'effet est antérieure à ce jour (non rétroactif).
     *
     * @param  array{permissions?:array<int,string>, organization_unit_id?:string|null, amount_limit?:float|null, start_at?:string|null, end_at?:string|null, reason?:string|null, approved_by?:string|null}  $opts
     */
    public function grant(User $delegator, User $delegate, string $roleName, array $opts = []): Delegation
    {
        $role = Role::query()->where('name', $roleName)->firstOrFail();

        $start = $opts['start_at'] ?? now()->toDateString();
        if (Carbon::parse($start)->startOfDay()->lt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                'delegation' => 'Une délégation ne peut pas prendre effet dans le passé (non rétroactive).',
            ]);
        }

        // Permissions effectivement déléguées : le sous-ensemble demandé, sinon toutes celles du rôle.
        $rolePermissions = $role->permissions()->pluck('name')->all();
        $requested = $opts['permissions'] ?? $rolePermissions;
        $requested = array_values(array_intersect($requested, $rolePermissions));

        if ($requested === []) {
            throw ValidationException::withMessages([
                'delegation' => 'Aucune permission déléguable : le rôle ne porte pas les permissions demandées.',
            ]);
        }

        // On ne délègue que ce que l'on possède.
        foreach ($requested as $permission) {
            if (! $delegator->can($permission)) {
                throw ValidationException::withMessages([
                    'delegation' => "Délégation impossible : le délégant ne détient pas la permission « {$permission} ».",
                ]);
            }
        }

        // Les délégations sont bornées dans le temps (datées) : à défaut d'échéance, terme d'un an.
        $end = $opts['end_at'] ?? Carbon::parse($start)->addYear()->endOfDay()->toDateTimeString();

        return DB::transaction(function () use ($delegator, $delegate, $role, $requested, $rolePermissions, $start, $end, $opts) {
            $delegation = Delegation::query()->create([
                'delegator_id' => $delegator->id,
                'delegate_id' => $delegate->id,
                'role_id' => $role->id,
                'organization_unit_id' => $opts['organization_unit_id'] ?? null,
                'amount_limit' => $opts['amount_limit'] ?? null,
                'start_at' => $start,
                'end_at' => $end,
                'status' => 'active',
                'reason' => $opts['reason'] ?? null,
                'approved_by' => $opts['approved_by'] ?? null,
            ]);

            // On ne matérialise les permissions que si un sous-ensemble strict est délégué.
            if (count($requested) < count($rolePermissions)) {
                foreach ($requested as $permission) {
                    $delegation->permissions()->create(['permission_name' => $permission]);
                }
            }

            $this->audit->log('delegation.granted', $delegation, null, [
                'delegate_id' => $delegate->id,
                'role' => $role->name,
                'permissions' => $requested,
                'amount_limit' => $opts['amount_limit'] ?? null,
                'start_at' => $start,
                'end_at' => $end,
            ]);

            return $delegation;
        });
    }

    /** Révoque une délégation (prend fin ce jour ; n'annule jamais les actes déjà accomplis). */
    public function revoke(Delegation $delegation, ?string $reason = null): Delegation
    {
        if ($delegation->status !== 'active') {
            throw ValidationException::withMessages(['delegation' => 'Cette délégation n\'est pas active.']);
        }

        $before = $delegation->only(['status', 'end_at']);
        $delegation->update([
            'status' => 'revoked',
            'end_at' => now(),
            'reason' => $reason ?? $delegation->reason,
        ]);

        $this->audit->log('delegation.revoked', $delegation, $before, $delegation->only(['status', 'end_at']));

        return $delegation->fresh();
    }

    /**
     * Délégations actives dont $user est le délégataire à une date donnée.
     *
     * @return Collection<int, Delegation>
     */
    public function activeDelegationsFor(User $user, ?string $day = null): Collection
    {
        $day = $day ?? now()->toDateString();

        return Delegation::query()
            ->activeOn($day)
            ->where('delegate_id', $user->id)
            ->with(['permissions', 'role.permissions'])
            ->get();
    }

    /**
     * Permissions détenues par $user PAR DÉLÉGATION à une date donnée.
     *
     * @return array<int, string>
     */
    public function delegatedPermissions(User $user, ?string $day = null): array
    {
        $names = [];
        foreach ($this->activeDelegationsFor($user, $day) as $delegation) {
            $specific = $delegation->permissions->pluck('permission_name')->all();
            $names = array_merge($names, $specific !== [] ? $specific : $delegation->role->permissions->pluck('name')->all());
        }

        return array_values(array_unique($names));
    }

    /** $user détient-il cette permission par délégation active ? */
    public function hasDelegatedPermission(User $user, string $permission, ?string $day = null): bool
    {
        return in_array($permission, $this->delegatedPermissions($user, $day), true);
    }

    /**
     * Plafond de montant délégué à $user pour une permission (le plus élevé parmi les délégations la
     * portant ; null = aucune limite déléguée / pas de délégation).
     */
    public function delegatedAmountLimit(User $user, string $permission, ?string $day = null): ?float
    {
        $limits = [];
        foreach ($this->activeDelegationsFor($user, $day) as $delegation) {
            $specific = $delegation->permissions->pluck('permission_name')->all();
            $covers = $specific !== []
                ? in_array($permission, $specific, true)
                : $delegation->role->permissions->pluck('name')->contains($permission);
            if ($covers) {
                $limits[] = $delegation->amount_limit === null ? null : (float) $delegation->amount_limit;
            }
        }

        if ($limits === [] || in_array(null, $limits, true)) {
            return null;
        }

        return max($limits);
    }
}
