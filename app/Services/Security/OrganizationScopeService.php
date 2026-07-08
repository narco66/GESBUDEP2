<?php

namespace App\Services\Security;

use App\Enums\NeedStatus;
use App\Models\Commitment;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class OrganizationScopeService
{
    /**
     * Périmètre organisationnel d'un utilisateur, avec DESCENTE HIÉRARCHIQUE (Lot 3) : les unités
     * directement affectées ET toutes leurs sous-structures (un directeur voit ses services). Un rôle
     * global (administrateur/administrateur_fonctionnel/auditeur/decideur) n'est pas filtré (null).
     *
     * @return array<string>|null null = pas de filtre (accès global)
     */
    public function organizationUnitIdsFor(?User $user = null, bool $withDescendants = true): ?array
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return [];
        }

        if ($user->hasRole(['administrateur', 'administrateur_fonctionnel', 'auditeur', 'decideur'])) {
            return null;
        }

        $ids = $user->assignments()
            ->currentlyActive()
            ->pluck('organization_unit_id')
            ->all();

        if (! $ids) {
            return [];
        }

        $scopeIds = $ids;

        // Validateurs : remonter la chaîne hiérarchique (ex. besoin rattaché à la direction
        // alors que le chef est affecté au service enfant).
        if ($user->can('needs.validate')) {
            $scopeIds = array_values(array_unique(array_merge($scopeIds, $this->withAncestors($ids))));
        }

        if ($withDescendants) {
            $scopeIds = array_values(array_unique(array_merge($scopeIds, $this->withDescendants($ids))));
        }

        return $scopeIds;
    }

    /**
     * Remonte la hiérarchie parent→racine pour chaque unité (sans inclure les frères/sœurs).
     *
     * @param  array<int, string>  $ids
     * @return array<int, string>
     */
    public function withAncestors(array $ids): array
    {
        $seen = [];
        foreach ($ids as $id) {
            $current = OrganizationUnit::query()->find($id);
            while ($current) {
                if (isset($seen[$current->id])) {
                    break;
                }
                $seen[$current->id] = true;
                if (! $current->parent_id) {
                    break;
                }
                $current = OrganizationUnit::query()->find($current->parent_id);
            }
        }

        return array_keys($seen);
    }

    /**
     * Étend une liste d'unités à toutes leurs descendantes (hiérarchie parent→enfants), au sein de la
     * même version organisationnelle. BFS sur l'adjacence `parent_id`.
     *
     * @param  array<int, string>  $ids
     * @return array<int, string>
     */
    public function withDescendants(array $ids): array
    {
        $childrenByParent = OrganizationUnit::query()
            ->get(['id', 'parent_id'])
            ->groupBy('parent_id');

        $seen = [];
        $queue = array_values($ids);
        while ($queue !== []) {
            $current = array_shift($queue);
            if (isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            foreach ($childrenByParent->get($current, collect()) as $child) {
                if (! isset($seen[$child->id])) {
                    $queue[] = $child->id;
                }
            }
        }

        return array_keys($seen);
    }

    /**
     * Unités directement affectées (sans descente hiérarchique) — périmètre « mon service ».
     *
     * @return array<int, string>
     */
    public function directOrganizationUnitIdsFor(?User $user = null): ?array
    {
        return $this->organizationUnitIdsFor($user, withDescendants: false);
    }

    /**
     * Périmètre « ma direction » : remonte aux directions parentes des affectations puis inclut
     * toutes leurs sous-structures.
     *
     * @return array<int, string>|null
     */
    public function directionOrganizationUnitIdsFor(?User $user = null): ?array
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return [];
        }

        if ($user->hasRole(['administrateur', 'administrateur_fonctionnel', 'auditeur', 'decideur'])) {
            return null;
        }

        $directIds = $this->directOrganizationUnitIdsFor($user) ?? [];
        if ($directIds === []) {
            return [];
        }

        $units = OrganizationUnit::query()->whereIn('id', $directIds)->get(['id', 'parent_id']);
        $directionRoots = [];

        foreach ($units as $unit) {
            $directionRoots[] = $this->findDirectionAncestorId($unit) ?? $unit->id;
        }

        return $this->withDescendants(array_values(array_unique($directionRoots)));
    }

    /** Unité organisationnelle principale de l'utilisateur (affectation active is_primary). */
    public function primaryOrganizationUnitId(?User $user = null): ?string
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return null;
        }

        $assignment = $user->assignments()
            ->currentlyActive()
            ->orderByDesc('is_primary')
            ->orderByDesc('start_date')
            ->first();

        return $assignment?->organization_unit_id;
    }

    /** L'utilisateur peut-il rattacher un besoin à cette unité organisationnelle ? */
    public function userCanAssignOrganizationUnit(?string $unitId, ?User $user = null): bool
    {
        if (! $unitId) {
            return false;
        }

        $ids = $this->organizationUnitIdsFor($user);
        if ($ids === null) {
            return true;
        }

        return in_array($unitId, $ids, true);
    }

    /** Unités organisationnelles sélectionnables (version active, dans le périmètre utilisateur). */
    public function selectableOrganizationUnits(string $versionId, ?User $user = null): Collection
    {
        $query = OrganizationUnit::query()
            ->where('version_id', $versionId)
            ->orderBy('code');

        $ids = $this->organizationUnitIdsFor($user);
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        return $query->get();
    }

    /**
     * Liste affichée dans le formulaire « Structure demandeuse » : référentiel CEEAC complet
     * (version active), avec inclusion de la structure déjà rattachée en mode édition.
     * La validation à l'enregistrement reste assurée par userCanAssignOrganizationUnit().
     */
    public function organizationUnitsForForm(string $versionId, ?string $includeUnitId = null): Collection
    {
        $units = OrganizationUnit::query()
            ->where('version_id', $versionId)
            ->orderBy('code')
            ->get();

        if ($includeUnitId && ! $units->contains('id', $includeUnitId)) {
            $extra = OrganizationUnit::query()->find($includeUnitId);
            if ($extra) {
                $units = $units->push($extra)->sortBy('code')->values();
            }
        }

        return $units;
    }

    /** L'utilisateur peut-il accéder à ce besoin (périmètre org + besoins personnels) ? */
    public function userCanAccessNeed(Need $need, ?User $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return false;
        }

        if ($this->isOwnNeed($need, $user)) {
            return true;
        }

        $ids = $this->organizationUnitIdsFor($user);
        if ($ids === null) {
            return true;
        }

        return in_array($need->organization_unit_id, $ids, true);
    }

    /** @param Builder<Need> $query */
    public function scopeNeeds(Builder $query, ?User $user = null): Builder
    {
        $user = $user ?? auth()->user();
        $ids = $this->organizationUnitIdsFor($user);
        if ($ids === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($ids, $user) {
            $q->whereIn('organization_unit_id', $ids);
            if ($user) {
                $q->orWhere(fn (Builder $sub) => $sub
                    ->where(fn (Builder $owner) => $owner
                        ->where('requester_id', $user->id)
                        ->orWhere('created_by', $user->id)));
            }
        });
    }

    /**
     * Filtre de liste « Mes brouillons » : brouillons créés par l'utilisateur courant.
     *
     * @param  Builder<Need>  $query
     */
    public function scopeMyDrafts(Builder $query, ?User $user = null): Builder
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('status', NeedStatus::Draft->value)
            ->where(fn (Builder $q) => $q->where('requester_id', $user->id)->orWhere('created_by', $user->id));
    }

    private function isOwnNeed(Need $need, User $user): bool
    {
        return $need->requester_id === $user->id || $need->created_by === $user->id;
    }

    public function findDirectionAncestor(OrganizationUnit $unit): ?OrganizationUnit
    {
        $current = $unit;
        $visited = [];

        while ($current && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            $current->loadMissing('type');
            if ($current->type?->code === 'direction') {
                return $current;
            }
            if (! $current->parent_id) {
                break;
            }
            $current = OrganizationUnit::query()->find($current->parent_id);
        }

        return null;
    }

    public function findDepartmentAncestor(OrganizationUnit $unit): ?OrganizationUnit
    {
        $current = $unit;
        $visited = [];

        while ($current && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            $current->loadMissing('type');
            if (in_array($current->type?->code, ['dept_institutionnel', 'dept_appui', 'dept_technique'], true)) {
                return $current;
            }
            if (! $current->parent_id) {
                break;
            }
            $current = OrganizationUnit::query()->find($current->parent_id);
        }

        return null;
    }

    private function findDirectionAncestorId(OrganizationUnit $unit): ?string
    {
        return $this->findDirectionAncestor($unit)?->id ?? $unit->id;
    }

    /**
     * Périmètre appliqué aux engagements : l'unité organisationnelle d'un engagement est
     * celle de son besoin d'origine (les engagements ne portent pas directement d'unité).
     * Un utilisateur global (rôle transverse) voit tout ; sinon seuls les engagements dont
     * le besoin relève de son périmètre sont visibles/actionnables (anti-IDOR horizontal).
     *
     * @param  Builder<Commitment>  $query
     */
    public function scopeCommitments(Builder $query, ?User $user = null): Builder
    {
        $ids = $this->organizationUnitIdsFor($user);
        if ($ids === null) {
            return $query;
        }

        return $query->whereHas('need', fn ($q) => $q->whereIn('organization_unit_id', $ids));
    }

    /**
     * Périmètre appliqué aux liquidations : l'unité organisationnelle d'une liquidation est celle
     * du besoin d'origine de son engagement (liquidation → engagement → besoin → unité). Un
     * utilisateur global voit tout ; sinon seules les liquidations de son périmètre sont
     * visibles/actionnables (anti-IDOR horizontal).
     *
     * @param  Builder<Liquidation>  $query
     */
    public function scopeLiquidations(Builder $query, ?User $user = null): Builder
    {
        $ids = $this->organizationUnitIdsFor($user);
        if ($ids === null) {
            return $query;
        }

        return $query->whereHas('commitment.need', fn ($q) => $q->whereIn('organization_unit_id', $ids));
    }

    /**
     * Périmètre appliqué aux ordonnancements : l'unité organisationnelle d'un ordonnancement est
     * celle du besoin d'origine de sa liquidation (ordonnancement → liquidation → engagement → besoin
     * → unité). Un utilisateur global voit tout ; sinon seuls les ordonnancements de son périmètre
     * sont visibles/actionnables (anti-IDOR horizontal).
     *
     * @param  Builder<PaymentOrder>  $query
     */
    public function scopePaymentOrders(Builder $query, ?User $user = null): Builder
    {
        $ids = $this->organizationUnitIdsFor($user);
        if ($ids === null) {
            return $query;
        }

        return $query->whereHas('liquidation.commitment.need', fn ($q) => $q->whereIn('organization_unit_id', $ids));
    }

    /**
     * Périmètre appliqué aux paiements : l'unité organisationnelle d'un paiement est celle du besoin
     * d'origine de son ordonnancement (paiement → ordonnancement → liquidation → engagement → besoin
     * → unité). Un utilisateur global voit tout ; sinon seuls les paiements de son périmètre sont
     * visibles/actionnables (anti-IDOR horizontal).
     *
     * @param  Builder<Payment>  $query
     */
    public function scopePayments(Builder $query, ?User $user = null): Builder
    {
        $ids = $this->organizationUnitIdsFor($user);
        if ($ids === null) {
            return $query;
        }

        return $query->whereHas('paymentOrder.liquidation.commitment.need', fn ($q) => $q->whereIn('organization_unit_id', $ids));
    }

    /**
     * Périmètre appliqué aux enregistrements du module de suivi (anomalies, écarts de rapprochement,
     * alertes, plans d'action). Ces entités portent directement une colonne `organization_unit_id`
     * (renseignée à la détection quand le dossier source relève d'une unité). Un utilisateur global
     * (administrateur/administrateur_fonctionnel/auditeur/decideur) voit tout ; sinon seuls les
     * enregistrements de son périmètre — ou non rattachés à une unité (transversaux) — sont visibles.
     *
     * @param  Builder<Model>  $query
     */
    public function scopeMonitoring(Builder $query, ?User $user = null, string $column = 'organization_unit_id'): Builder
    {
        $ids = $this->organizationUnitIdsFor($user);
        if ($ids === null) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereIn($column, $ids)->orWhereNull($column));
    }
}
