<?php

namespace App\Services\Expenditure;

use App\Models\ActingAssignment;
use App\Models\Delegation;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\UserAssignment;
use Illuminate\Support\Collection;

/**
 * Candidat habilité à valider une expression de besoins (N1 ou N2).
 */
readonly class NeedValidationCandidate
{
    public function __construct(
        public User $user,
        public string $level,
        public string $mode,
        public ?string $organizationUnitId = null,
        public ?string $positionId = null,
        public ?string $positionCode = null,
        public ?User $delegator = null,
        public ?string $actingForUserId = null,
        public ?string $delegationId = null,
    ) {}

    public function label(): string
    {
        return match ($this->mode) {
            'delegate' => 'délégataire'.($this->delegator ? ' (délégant : '.$this->delegator->display_name.')' : ''),
            'acting' => 'intérimaire / suppléant',
            default => 'titulaire',
        };
    }
}
