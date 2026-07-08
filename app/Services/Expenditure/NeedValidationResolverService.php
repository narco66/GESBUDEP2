<?php

namespace App\Services\Expenditure;

use App\Models\ActingAssignment;
use App\Models\Delegation;
use App\Models\Need;
use App\Models\NeedValidationLog;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\UserAssignment;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Résout et contrôle les validateurs N1/N2 d'une expression de besoins selon la structure
 * organisationnelle du demandeur, les circuits spécifiques CEEAC, les postes titulaires,
 * les intérims et les délégations.
 */
class NeedValidationResolverService
{
    private const POSITION_CHEF_SERVICE = 'PST-CHEF-SERVICE';

    private const POSITION_DIRECTEUR = 'PST-DIRECTEUR';

    private const POSITION_COMMISSAIRE = 'PST-COMMISSAIRE';

    private const POSITION_SG = 'PST-SG';

    public function __construct(
        private readonly OrganizationScopeService $orgScope,
        private readonly NeedValidationStructureMatcher $structureMatcher,
    ) {}

    /** @return array{circuit: ?string, circuit_label: ?string, root_code: ?string} */
    public function describeCircuit(Need $need): array
    {
        $rule = $this->structureMatcher->resolve($need);

        return [
            'circuit' => $rule?->code,
            'circuit_label' => $rule?->label,
            'root_code' => $rule?->rootUnitCode ?: null,
        ];
    }

    /** Assigne les validateurs proposés N1 et N2 lors de la soumission. */
    public function assignValidators(Need $need): Need
    {
        $need->loadMissing('organizationUnit.type');

        $n1 = $this->resolvePrimaryN1($need);
        $n2 = $this->resolvePrimaryN2($need);

        $need->update([
            'assigned_n1_user_id' => $n1?->user->id,
            'assigned_n2_user_id' => $n2?->user->id,
        ]);

        return $need->fresh(['assignedN1User', 'assignedN2User']);
    }

    public function resolvePrimaryN1(Need $need): ?NeedValidationCandidate
    {
        return $this->eligibleForN1($need)->first();
    }

    public function resolvePrimaryN2(Need $need): ?NeedValidationCandidate
    {
        return $this->eligibleForN2($need)->first();
    }

    /** @return Collection<int, NeedValidationCandidate> */
    public function eligibleForN1(Need $need): Collection
    {
        return $this->mergeCandidates(
            $this->titularN1Candidates($need),
            $this->actingCandidates($need, 'n1'),
            $this->delegationCandidates($need, 'n1'),
        );
    }

    /** @return Collection<int, NeedValidationCandidate> */
    public function eligibleForN2(Need $need): Collection
    {
        return $this->mergeCandidates(
            $this->titularN2Candidates($need),
            $this->actingCandidates($need, 'n2'),
            $this->delegationCandidates($need, 'n2'),
        );
    }

    /** @return Collection<int, User> */
    public function notifiableUsersForLevel(Need $need, string $level): Collection
    {
        $candidates = $level === 'n2' ? $this->eligibleForN2($need) : $this->eligibleForN1($need);

        return $candidates
            ->map(fn (NeedValidationCandidate $c) => $c->user)
            ->unique('id')
            ->values();
    }

    public function findCandidateForUser(Need $need, User $user, string $level): ?NeedValidationCandidate
    {
        $eligible = $level === 'n2' ? $this->eligibleForN2($need) : $this->eligibleForN1($need);

        return $eligible->first(fn (NeedValidationCandidate $c) => $c->user->id === $user->id);
    }

    public function assertCanPerformN1(Need $need, User $user): NeedValidationCandidate
    {
        return $this->assertCanPerform($need, $user, 'n1');
    }

    public function assertCanPerformN2(Need $need, User $user): NeedValidationCandidate
    {
        return $this->assertCanPerform($need, $user, 'n2');
    }

    public function logValidation(
        Need $need,
        User $user,
        string $level,
        string $decision,
        NeedValidationCandidate $candidate,
        ?string $observations = null,
        ?string $ipAddress = null,
        ?string $commitmentId = null,
    ): NeedValidationLog {
        return NeedValidationLog::query()->create([
            'need_id' => $need->id,
            'level' => $level,
            'user_id' => $user->id,
            'decision' => $decision,
            'authorization_mode' => $candidate->mode,
            'organization_unit_id' => $candidate->organizationUnitId,
            'position_id' => $candidate->positionId,
            'delegator_id' => $candidate->delegator?->id,
            'acting_for_user_id' => $candidate->actingForUserId,
            'delegation_id' => $candidate->delegationId,
            'commitment_id' => $commitmentId,
            'observations' => $observations,
            'ip_address' => $ipAddress,
            'validated_at' => now(),
        ]);
    }

    public function logSystemEvent(
        Need $need,
        User $user,
        string $level,
        string $decision,
        ?string $observations = null,
        ?string $commitmentId = null,
        ?string $ipAddress = null,
    ): NeedValidationLog {
        return NeedValidationLog::query()->create([
            'need_id' => $need->id,
            'level' => $level,
            'user_id' => $user->id,
            'decision' => $decision,
            'authorization_mode' => 'system',
            'commitment_id' => $commitmentId,
            'observations' => $observations,
            'ip_address' => $ipAddress,
            'validated_at' => now(),
        ]);
    }

    private function assertCanPerform(Need $need, User $user, string $level): NeedValidationCandidate
    {
        $candidate = $this->findCandidateForUser($need, $user, $level);

        if (! $candidate) {
            $label = $level === 'n2' ? 'N2' : 'N1';
            throw ValidationException::withMessages([
                'authorization' => "Vous n'êtes pas habilité à valider au niveau {$label} pour cette expression de besoins.",
            ]);
        }

        return $candidate;
    }

    /** @return Collection<int, NeedValidationCandidate> */
    private function titularN1Candidates(Need $need): Collection
    {
        $unit = $need->organizationUnit;
        if (! $unit) {
            return collect();
        }

        $structureRule = $this->structureMatcher->resolve($need);
        if ($structureRule?->exclusive) {
            return $this->structureN1Candidates($need, $structureRule);
        }

        $direction = $this->orgScope->findDirectionAncestor($unit);
        $candidates = collect();

        foreach ($this->serviceUnitsForNeed($unit, $direction) as $serviceUnit) {
            $this->pushTitular($candidates, $serviceUnit, self::POSITION_CHEF_SERVICE, 'n1');
        }

        if ($direction) {
            $this->pushTitular($candidates, $direction, self::POSITION_DIRECTEUR, 'n1');
        }

        return $candidates;
    }

    /** @return Collection<int, NeedValidationCandidate> */
    private function titularN2Candidates(Need $need): Collection
    {
        $unit = $need->organizationUnit;
        if (! $unit) {
            return collect();
        }

        $structureRule = $this->structureMatcher->resolve($need);
        if ($structureRule?->exclusive) {
            return $this->structureN2Candidates($need, $structureRule);
        }

        $direction = $this->orgScope->findDirectionAncestor($unit);
        $department = $this->orgScope->findDepartmentAncestor($unit);
        $candidates = collect();

        $department?->loadMissing('type');

        if ($department && $this->isTechnicalContext($department, $direction)) {
            $this->pushTitular($candidates, $department, self::POSITION_COMMISSAIRE, 'n2');
        }

        if ($department && $department->type?->code === 'dept_appui') {
            $this->pushTitular($candidates, $department, self::POSITION_SG, 'n2');
        }

        if ($direction) {
            $this->pushTitular($candidates, $direction, self::POSITION_DIRECTEUR, 'n2');

            foreach ($this->serviceUnitsUnderDirection($direction) as $serviceUnit) {
                $this->pushTitular($candidates, $serviceUnit, self::POSITION_CHEF_SERVICE, 'n2');
            }
        }

        return $candidates;
    }

    /** @return Collection<int, NeedValidationCandidate> */
    private function structureN1Candidates(Need $need, NeedValidationStructureRule $rule): Collection
    {
        $candidates = collect();
        $serviceUnit = $this->serviceUnitInStructure($need);

        if (! $serviceUnit) {
            return $candidates;
        }

        foreach ($rule->n1PositionCodes as $positionCode) {
            $this->pushTitular($candidates, $serviceUnit, $positionCode, 'n1');
        }

        return $candidates;
    }

    /** @return Collection<int, NeedValidationCandidate> */
    private function structureN2Candidates(Need $need, NeedValidationStructureRule $rule): Collection
    {
        $candidates = collect();
        $anchor = $this->structureMatcher->n2AnchorUnit($rule, $need);

        if (! $anchor) {
            return $candidates;
        }

        foreach ($rule->n2PositionCodes as $positionCode) {
            $this->pushTitular($candidates, $anchor, $positionCode, 'n2');
        }

        return $candidates;
    }

    /** @return Collection<int, NeedValidationCandidate> */
    private function actingCandidates(Need $need, string $level): Collection
    {
        $structureRule = $this->structureMatcher->resolve($need);
        $today = now()->toDateString();
        $scopeIds = $this->scopeUnitIds($need);
        $positionCodes = $this->positionCodesForLevel($level, $structureRule);

        if ($positionCodes === []) {
            return collect();
        }

        $positions = Position::query()->whereIn('code', $positionCodes)->get()->keyBy('code');

        return ActingAssignment::query()
            ->activeOn($today)
            ->whereIn('organization_unit_id', $scopeIds)
            ->whereIn('position_id', $positions->pluck('id'))
            ->with(['actingUser', 'titularUser', 'position', 'organizationUnit'])
            ->get()
            ->map(function (ActingAssignment $acting) use ($level, $positionCodes) {
                $user = $acting->actingUser;
                if (! $user || ! $user->can('needs.validate')) {
                    return null;
                }

                $positionCode = $acting->position?->code;
                if (! in_array($positionCode, $positionCodes, true)) {
                    return null;
                }

                return new NeedValidationCandidate(
                    user: $user,
                    level: $level,
                    mode: 'acting',
                    organizationUnitId: $acting->organization_unit_id,
                    positionId: $acting->position_id,
                    positionCode: $positionCode,
                    actingForUserId: $acting->titular_user_id,
                );
            })
            ->filter()
            ->values();
    }

    /** @return Collection<int, NeedValidationCandidate> */
    private function delegationCandidates(Need $need, string $level): Collection
    {
        $today = now()->toDateString();
        $scopeIds = $this->scopeUnitIds($need);

        return Delegation::query()
            ->activeOn($today)
            ->whereIn('organization_unit_id', $scopeIds)
            ->where(fn ($q) => $q
                ->where('validation_level', $level)
                ->orWhere('validation_level', 'both'))
            ->with(['delegate', 'delegator'])
            ->get()
            ->map(function (Delegation $delegation) use ($level) {
                $user = $delegation->delegate;
                if (! $user) {
                    return null;
                }

                if (! $user->can('needs.validate') && ! $this->delegateHasValidationPermission($delegation)) {
                    return null;
                }

                return new NeedValidationCandidate(
                    user: $user,
                    level: $level,
                    mode: 'delegate',
                    organizationUnitId: $delegation->organization_unit_id,
                    delegator: $delegation->delegator,
                    delegationId: $delegation->id,
                );
            })
            ->filter()
            ->values();
    }

    /** @return array<int, string> */
    private function positionCodesForLevel(string $level, ?NeedValidationStructureRule $rule): array
    {
        if ($rule?->exclusive) {
            return $level === 'n2' ? $rule->n2PositionCodes : $rule->n1PositionCodes;
        }

        return $level === 'n2'
            ? [self::POSITION_COMMISSAIRE, self::POSITION_SG, self::POSITION_DIRECTEUR, self::POSITION_CHEF_SERVICE]
            : [self::POSITION_CHEF_SERVICE, self::POSITION_DIRECTEUR];
    }

    private function delegateHasValidationPermission(Delegation $delegation): bool
    {
        if ($delegation->permissions()->exists()) {
            return $delegation->permissions()->where('permission_name', 'needs.validate')->exists();
        }

        return $delegation->role?->hasPermissionTo('needs.validate') ?? false;
    }

    /** @param  Collection<int, NeedValidationCandidate>  $target */
    private function pushTitular(
        Collection $target,
        OrganizationUnit $unit,
        string $positionCode,
        string $level,
    ): void {
        $holder = $this->findPositionHolder($positionCode, $unit->id);
        if (! $holder || ! $holder->can('needs.validate')) {
            return;
        }

        $position = Position::query()->where('code', $positionCode)->first();

        $target->push(new NeedValidationCandidate(
            user: $holder,
            level: $level,
            mode: 'titular',
            organizationUnitId: $unit->id,
            positionId: $position?->id,
            positionCode: $positionCode,
        ));
    }

    private function findPositionHolder(string $positionCode, string $organizationUnitId): ?User
    {
        $assignment = UserAssignment::query()
            ->currentlyActive()
            ->where('organization_unit_id', $organizationUnitId)
            ->whereHas('position', fn ($q) => $q->where('code', $positionCode))
            ->orderByDesc('is_primary')
            ->orderByDesc('start_date')
            ->first();

        return $assignment?->user;
    }

    /** @return array<int, string> */
    private function scopeUnitIds(Need $need): array
    {
        if (! $need->organization_unit_id) {
            return [];
        }

        $structureRule = $this->structureMatcher->resolve($need);
        if ($structureRule?->exclusive && $structureRule->rootUnitId) {
            return $this->orgScope->withDescendants([$structureRule->rootUnitId]);
        }

        return $this->orgScope->withAncestors([$need->organization_unit_id]);
    }

    private function serviceUnitInStructure(Need $need): ?OrganizationUnit
    {
        $unit = $need->organizationUnit;
        if (! $unit) {
            return null;
        }

        foreach ($this->structureMatcher->ancestorChain($unit) as $ancestor) {
            $ancestor->loadMissing('type');
            if ($ancestor->type?->code === 'service') {
                return $ancestor;
            }
        }

        return null;
    }

    /** @return array<int, OrganizationUnit> */
    private function serviceUnitsForNeed(OrganizationUnit $unit, ?OrganizationUnit $direction): array
    {
        $unit->loadMissing('type');
        if ($unit->type?->code === 'service') {
            return [$unit];
        }

        if ($direction && $unit->id !== $direction->id) {
            $parent = OrganizationUnit::query()->find($unit->parent_id);
            if ($parent?->type?->code === 'service') {
                return [$parent];
            }
        }

        return [];
    }

    /** @return Collection<int, OrganizationUnit> */
    private function serviceUnitsUnderDirection(OrganizationUnit $direction): Collection
    {
        return OrganizationUnit::query()
            ->where('parent_id', $direction->id)
            ->whereHas('type', fn ($q) => $q->where('code', 'service'))
            ->orderBy('code')
            ->get();
    }

    private function isTechnicalContext(OrganizationUnit $department, ?OrganizationUnit $direction): bool
    {
        $department->loadMissing('type');

        return $department->type?->code === 'dept_technique'
            || ($direction && $this->orgScope->findDepartmentAncestor($direction)?->type?->code === 'dept_technique');
    }

    /**
     * @param  Collection<int, NeedValidationCandidate>  ...$groups
     * @return Collection<int, NeedValidationCandidate>
     */
    private function mergeCandidates(Collection ...$groups): Collection
    {
        $seen = [];

        return collect($groups)
            ->flatten(1)
            ->filter(function (NeedValidationCandidate $candidate) use (&$seen) {
                if (isset($seen[$candidate->user->id])) {
                    return false;
                }
                $seen[$candidate->user->id] = true;

                return true;
            })
            ->values();
    }
}
