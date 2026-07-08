<?php

namespace App\Services\Expenditure;

/**
 * Règle de circuit N1/N2 pour une structure organisationnelle spécifique CEEAC.
 */
readonly class NeedValidationStructureRule
{
    /**
     * @param  array<int, string>  $rootCodes
     * @param  array<int, string>  $rootPrefixes
     * @param  array<int, string>  $n1PositionCodes
     * @param  array<int, string>  $n2PositionCodes
     */
    public function __construct(
        public string $code,
        public string $label,
        public array $rootCodes = [],
        public array $rootPrefixes = [],
        public array $unitTypes = [],
        public array $n1PositionCodes = ['PST-CHEF-SERVICE'],
        public array $n2PositionCodes = [],
        public string $n2Anchor = 'root',
        public ?string $n2ParentRootCode = null,
        public bool $exclusive = true,
        public string $rootUnitId = '',
        public string $rootUnitCode = '',
    ) {}

    public function matchesUnitCode(string $code): bool
    {
        if (in_array($code, $this->rootCodes, true)) {
            return true;
        }

        foreach ($this->rootPrefixes as $prefix) {
            if (str_starts_with($code, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
