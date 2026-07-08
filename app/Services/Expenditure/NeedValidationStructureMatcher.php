<?php

namespace App\Services\Expenditure;

use App\Models\Need;
use App\Models\OrganizationUnit;

/**
 * Identifie la règle de circuit applicable à une expression de besoins.
 */
class NeedValidationStructureMatcher
{
    /** @var array<int, NeedValidationStructureRule>|null */
    private static ?array $cachedRules = null;

    public function resolve(Need $need): ?NeedValidationStructureRule
    {
        $unit = $need->organizationUnit;
        if (! $unit) {
            return null;
        }

        $chain = $this->ancestorChain($unit);

        foreach (self::rules() as $rule) {
            foreach ($chain as $ancestor) {
                if ($this->matchesRule($rule, $ancestor, $chain)) {
                    return new NeedValidationStructureRule(
                        code: $rule->code,
                        label: $rule->label,
                        rootCodes: $rule->rootCodes,
                        rootPrefixes: $rule->rootPrefixes,
                        unitTypes: $rule->unitTypes,
                        n1PositionCodes: $rule->n1PositionCodes,
                        n2PositionCodes: $rule->n2PositionCodes,
                        n2Anchor: $rule->n2Anchor,
                        n2ParentRootCode: $rule->n2ParentRootCode,
                        exclusive: $rule->exclusive,
                        rootUnitId: $this->resolveRootUnitId($rule, $chain)->id,
                        rootUnitCode: $this->resolveRootUnitId($rule, $chain)->code,
                    );
                }
            }
        }

        return null;
    }

    public function n2AnchorUnit(NeedValidationStructureRule $rule, Need $need): ?OrganizationUnit
    {
        $unit = $need->organizationUnit;
        if (! $unit) {
            return null;
        }

        $chain = $this->ancestorChain($unit);

        return match ($rule->n2Anchor) {
            'root' => OrganizationUnit::query()->find($rule->rootUnitId),
            'structure_rattachee' => $this->findTypedAncestor($chain, 'structure_rattachee', $rule->n2ParentRootCode),
            'centre_regional' => $this->findTypedAncestor($chain, 'centre_regional'),
            'direction' => $this->findTypedAncestor($chain, 'direction', $rule->n2ParentRootCode),
            'cabinet_direction' => $this->findCabinetDirection($chain, $rule->n2ParentRootCode),
            default => OrganizationUnit::query()->find($rule->rootUnitId),
        };
    }

    /** @return array<int, OrganizationUnit> */
    public function ancestorChain(OrganizationUnit $unit): array
    {
        $chain = [];
        $current = $unit;
        $visited = [];

        while ($current && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            $current->loadMissing('type');
            $chain[] = $current;
            if (! $current->parent_id) {
                break;
            }
            $current = OrganizationUnit::query()->find($current->parent_id);
        }

        return $chain;
    }

    /** @return array<int, NeedValidationStructureRule> */
    private static function rules(): array
    {
        if (self::$cachedRules !== null) {
            return self::$cachedRules;
        }

        self::$cachedRules = collect(NeedValidationStructureRules::definitions())
            ->map(fn (array $def) => new NeedValidationStructureRule(
                code: $def['code'],
                label: $def['label'],
                rootCodes: $def['root_codes'] ?? [],
                rootPrefixes: $def['root_prefixes'] ?? [],
                unitTypes: $def['unit_types'] ?? [],
                n1PositionCodes: $def['n1_position_codes'] ?? [NeedValidationStructureRules::POSITION_CHEF_SERVICE],
                n2PositionCodes: $def['n2_position_codes'] ?? [],
                n2Anchor: $def['n2_anchor'] ?? 'root',
                n2ParentRootCode: $def['n2_parent_root_code'] ?? null,
                exclusive: $def['exclusive'] ?? true,
            ))
            ->all();

        return self::$cachedRules;
    }

    /** @param  array<int, OrganizationUnit>  $chain */
    private function matchesRule(NeedValidationStructureRule $rule, OrganizationUnit $ancestor, array $chain): bool
    {
        if ($rule->matchesUnitCode($ancestor->code)) {
            return true;
        }

        if ($rule->unitTypes !== []) {
            $typeCode = $ancestor->type?->code;
            if ($typeCode && in_array($typeCode, $rule->unitTypes, true)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<int, OrganizationUnit>  $chain */
    private function resolveRootUnitId(NeedValidationStructureRule $rule, array $chain): OrganizationUnit
    {
        if ($rule->rootCodes !== []) {
            foreach ($chain as $ancestor) {
                if (in_array($ancestor->code, $rule->rootCodes, true)) {
                    return $ancestor;
                }
            }
        }

        if ($rule->unitTypes !== []) {
            foreach ($chain as $ancestor) {
                $ancestor->loadMissing('type');
                if (in_array($ancestor->type?->code, $rule->unitTypes, true)) {
                    return $ancestor;
                }
            }
        }

        foreach (array_reverse($chain) as $ancestor) {
            if ($rule->matchesUnitCode($ancestor->code)) {
                return $ancestor;
            }
        }

        return $chain[array_key_last($chain)] ?? $chain[0];
    }

    /** @param  array<int, OrganizationUnit>  $chain */
    private function findTypedAncestor(array $chain, string $typeCode, ?string $underParentCode = null): ?OrganizationUnit
    {
        foreach ($chain as $ancestor) {
            $ancestor->loadMissing('type');
            if ($ancestor->type?->code !== $typeCode) {
                continue;
            }

            if ($underParentCode === null) {
                return $ancestor;
            }

            $parent = $ancestor->parent_id ? OrganizationUnit::query()->find($ancestor->parent_id) : null;
            if ($parent && ($parent->code === $underParentCode || str_starts_with($parent->code, $underParentCode.'-'))) {
                return $ancestor;
            }
        }

        return null;
    }

    /** @param  array<int, OrganizationUnit>  $chain */
    private function findCabinetDirection(array $chain, ?string $cabinetCode): ?OrganizationUnit
    {
        foreach ($chain as $ancestor) {
            $ancestor->loadMissing('type');
            $isCabinet = $ancestor->type?->code === 'cabinet'
                || ($cabinetCode !== null && $ancestor->code === $cabinetCode);
            if (! $isCabinet) {
                continue;
            }

            return OrganizationUnit::query()
                ->where('parent_id', $ancestor->id)
                ->whereHas('type', fn ($q) => $q->where('code', 'direction'))
                ->orderBy('code')
                ->first();
        }

        return null;
    }
}
