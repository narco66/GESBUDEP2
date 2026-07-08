<?php

namespace App\Services\Security;

/**
 * Résultat d'une évaluation du moteur de décision d'accès (Lot 7). Immuable.
 */
final class AccessDecision
{
    /**
     * @param  array{kind:string, ref:string, label:string}|null  $escalation
     */
    public function __construct(
        public readonly bool $allowed,
        public readonly ?string $reason = null,
        public readonly ?string $detail = null,
        public readonly ?array $escalation = null,
    ) {}

    public static function allow(): self
    {
        return new self(true);
    }

    /**
     * @param  array{kind:string, ref:string, label:string}|null  $escalation
     */
    public static function deny(string $reason, string $detail, ?array $escalation = null): self
    {
        return new self(false, $reason, $detail, $escalation);
    }
}
