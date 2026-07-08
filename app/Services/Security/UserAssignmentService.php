<?php

namespace App\Services\Security;

use App\Enums\UserAssignmentStatus;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\UserAssignment;
use App\Services\Audit\AuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gestion métier des affectations organisationnelles : création, modification, clôture,
 * suspension, historisation et synchronisation des rôles applicatifs.
 */
class UserAssignmentService
{
    public function __construct(
        private readonly RoleConflictService $conflicts,
        private readonly OrganizationUnitHierarchyService $hierarchy,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor = null): UserAssignment
    {
        $actor = $actor ?? auth()->user();
        $payload = $this->normalizePayload($data);
        $this->validatePayload($payload);

        return DB::transaction(function () use ($payload, $actor) {
            $user = User::query()->findOrFail($payload['user_id']);
            $unit = OrganizationUnit::query()->findOrFail($payload['organization_unit_id']);
            $position = $payload['position_id']
                ? Position::query()->findOrFail($payload['position_id'])
                : null;

            $this->assertNoDuplicateActive($user->id, $unit->id, $position?->id);
            $this->assertPositionMatchesUnit($position, $unit);

            $roleName = $payload['role_name'] ?? $position?->default_role_code;
            if ($roleName) {
                $this->conflicts->assertAffectationAllowed($user, $roleName);
            }

            if ($payload['is_primary']) {
                $this->demoteOtherPrimaries($user->id, $payload['start_date']);
                $this->closePreviousTitularOnPost($position, $unit, $payload['start_date']);
            }

            $assignment = UserAssignment::query()->create([
                'user_id' => $user->id,
                'organization_unit_id' => $unit->id,
                'position_id' => $position?->id,
                'start_date' => $payload['start_date'],
                'end_date' => $payload['end_date'],
                'is_primary' => $payload['is_primary'],
                'status' => UserAssignmentStatus::Active->value,
                'reason' => $payload['reason'],
                'observations' => $payload['observations'],
                'supervisor_id' => $payload['supervisor_id'],
                'validated_by' => $payload['validated_by'] ?? $actor?->id,
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);

            if ($roleName) {
                $user->assignRole($roleName);
            }

            $this->audit->log('assignment.created', $assignment, null, $this->snapshot($assignment));

            return $assignment->fresh(['user', 'organizationUnit', 'position', 'supervisor']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(UserAssignment $assignment, array $data, ?User $actor = null): UserAssignment
    {
        $actor = $actor ?? auth()->user();

        if (in_array($assignment->status, [UserAssignmentStatus::Ended, UserAssignmentStatus::Expired], true)) {
            throw ValidationException::withMessages([
                'status' => 'Une affectation clôturée ou expirée ne peut pas être modifiée.',
            ]);
        }

        $before = $this->snapshot($assignment);
        $payload = $this->normalizePayload(array_merge($before, $data));
        $payload['user_id'] = $assignment->user_id;
        $this->validatePayload($payload, $assignment);

        return DB::transaction(function () use ($assignment, $payload, $actor, $before) {
            $position = $payload['position_id']
                ? Position::query()->findOrFail($payload['position_id'])
                : null;
            $unit = OrganizationUnit::query()->findOrFail($payload['organization_unit_id']);

            $this->assertNoDuplicateActive($assignment->user_id, $unit->id, $position?->id, $assignment->id);
            $this->assertPositionMatchesUnit($position, $unit);

            if ($payload['is_primary'] && ! $assignment->is_primary) {
                $this->demoteOtherPrimaries($assignment->user_id, $payload['start_date'], $assignment->id);
            }

            $assignment->update([
                'organization_unit_id' => $unit->id,
                'position_id' => $position?->id,
                'start_date' => $payload['start_date'],
                'end_date' => $payload['end_date'],
                'is_primary' => $payload['is_primary'],
                'reason' => $payload['reason'],
                'observations' => $payload['observations'],
                'supervisor_id' => $payload['supervisor_id'],
                'validated_by' => $payload['validated_by'] ?? $assignment->validated_by,
                'updated_by' => $actor?->id,
            ]);

            $this->audit->log('assignment.updated', $assignment->fresh(), $before, $this->snapshot($assignment));

            return $assignment->fresh(['user', 'organizationUnit', 'position', 'supervisor']);
        });
    }

    /** Mutation : clôture l'affectation principale active puis en crée une nouvelle. */
    public function transfer(User $user, array $data, ?string $reason = null, ?User $actor = null): UserAssignment
    {
        $actor = $actor ?? auth()->user();

        return DB::transaction(function () use ($user, $data, $reason, $actor) {
            $current = UserAssignment::query()
                ->where('user_id', $user->id)
                ->where('is_primary', true)
                ->where('status', UserAssignmentStatus::Active->value)
                ->orderByDesc('start_date')
                ->first();

            if ($current) {
                $this->end($current, $reason ?? 'Mutation vers une nouvelle structure.', null, $actor);
            }

            $data['user_id'] = $user->id;
            $data['is_primary'] = $data['is_primary'] ?? true;
            $data['reason'] = $data['reason'] ?? $reason;

            return $this->create($data, $actor);
        });
    }

    public function end(
        UserAssignment $assignment,
        ?string $reason = null,
        ?string $endDate = null,
        ?User $actor = null,
    ): UserAssignment {
        $actor = $actor ?? auth()->user();

        if ($assignment->status !== UserAssignmentStatus::Active) {
            throw ValidationException::withMessages(['status' => 'Seule une affectation active peut être clôturée.']);
        }

        $end = $endDate ?? now()->toDateString();
        if (Carbon::parse($end)->lt(Carbon::parse($assignment->start_date))) {
            throw ValidationException::withMessages(['end_date' => 'La date de fin doit être postérieure à la date de début.']);
        }

        $before = $this->snapshot($assignment);
        $assignment->update([
            'status' => UserAssignmentStatus::Ended->value,
            'end_date' => $end,
            'reason' => $reason ?? $assignment->reason,
            'updated_by' => $actor?->id,
        ]);

        $this->audit->log('assignment.ended', $assignment->fresh(), $before, $this->snapshot($assignment));

        return $assignment->fresh();
    }

    public function suspend(UserAssignment $assignment, ?string $reason = null, ?User $actor = null): UserAssignment
    {
        $actor = $actor ?? auth()->user();

        if ($assignment->status !== UserAssignmentStatus::Active) {
            throw ValidationException::withMessages(['status' => 'Seule une affectation active peut être suspendue.']);
        }

        $before = $this->snapshot($assignment);
        $assignment->update([
            'status' => UserAssignmentStatus::Suspended->value,
            'reason' => $reason ?? $assignment->reason,
            'updated_by' => $actor?->id,
        ]);

        $this->audit->log('assignment.suspended', $assignment->fresh(), $before, $this->snapshot($assignment));

        return $assignment->fresh();
    }

    public function reactivate(UserAssignment $assignment, ?string $reason = null, ?User $actor = null): UserAssignment
    {
        $actor = $actor ?? auth()->user();

        if ($assignment->status !== UserAssignmentStatus::Suspended) {
            throw ValidationException::withMessages([
                'status' => 'Seule une affectation suspendue peut être réactivée.',
            ]);
        }

        $this->assertNoDuplicateActive(
            $assignment->user_id,
            $assignment->organization_unit_id,
            $assignment->position_id,
            $assignment->id,
        );

        $before = $this->snapshot($assignment);
        $assignment->update([
            'status' => UserAssignmentStatus::Active->value,
            'reason' => $reason ?? $assignment->reason,
            'updated_by' => $actor?->id,
        ]);

        $this->audit->log('assignment.reactivated', $assignment->fresh(), $before, $this->snapshot($assignment));

        return $assignment->fresh();
    }

    public function setPrimary(UserAssignment $assignment, ?User $actor = null): UserAssignment
    {
        $actor = $actor ?? auth()->user();

        if (! $assignment->isCurrentlyActive()) {
            throw ValidationException::withMessages([
                'is_primary' => 'Seule une affectation active peut devenir principale.',
            ]);
        }

        return DB::transaction(function () use ($assignment, $actor) {
            $before = $this->snapshot($assignment);
            $this->demoteOtherPrimaries($assignment->user_id, now()->toDateString(), $assignment->id);

            $assignment->update([
                'is_primary' => true,
                'updated_by' => $actor?->id,
            ]);

            $this->audit->log('assignment.primary_set', $assignment->fresh(), $before, $this->snapshot($assignment));

            return $assignment->fresh();
        });
    }

    /** Marque comme expirées les affectations actives dont la date de fin est dépassée. */
    public function expireOverdue(): int
    {
        $today = now()->toDateString();
        $count = 0;

        UserAssignment::query()
            ->where('status', UserAssignmentStatus::Active->value)
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', $today)
            ->orderBy('id')
            ->chunkById(100, function ($assignments) use (&$count) {
                foreach ($assignments as $assignment) {
                    $before = $this->snapshot($assignment);
                    $assignment->update(['status' => UserAssignmentStatus::Expired->value]);
                    $this->audit->log('assignment.expired', $assignment->fresh(), $before, $this->snapshot($assignment));
                    $count++;
                }
            });

        return $count;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePayload(array $data): array
    {
        $serviceId = $this->nullableId($data['service_id'] ?? null);
        $directionId = $this->nullableId($data['direction_id'] ?? null);
        $departmentId = $this->nullableId($data['department_id'] ?? null);

        // Les listes département / direction / service priment sur organization_unit_id
        // (évite de conserver l'ancienne structure en édition).
        $organizationUnitId = $this->hierarchy->resolveTargetUnitId($serviceId, $directionId, $departmentId)
            ?? $this->nullableId($data['organization_unit_id'] ?? null);

        return [
            'user_id' => $data['user_id'] ?? null,
            'organization_unit_id' => $organizationUnitId,
            'department_id' => $departmentId,
            'direction_id' => $directionId,
            'service_id' => $serviceId,
            'position_id' => $data['position_id'] ?? null,
            'start_date' => $data['start_date'] ?? now()->toDateString(),
            'end_date' => $data['end_date'] ?? null,
            'is_primary' => (bool) ($data['is_primary'] ?? false),
            'reason' => isset($data['reason']) ? trim((string) $data['reason']) : null,
            'observations' => isset($data['observations']) ? trim((string) $data['observations']) : null,
            'supervisor_id' => $data['supervisor_id'] ?? null,
            'validated_by' => $data['validated_by'] ?? null,
            'role_name' => $data['role_name'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validatePayload(array $payload, ?UserAssignment $existing = null): void
    {
        if (! $payload['user_id']) {
            throw ValidationException::withMessages(['user_id' => 'L\'utilisateur est obligatoire.']);
        }

        $user = User::query()->find($payload['user_id']);
        if (! $user || $user->status !== 'active') {
            throw ValidationException::withMessages(['user_id' => 'L\'utilisateur doit exister et être actif.']);
        }

        if (! $payload['organization_unit_id']) {
            throw ValidationException::withMessages(['organization_unit_id' => 'La structure organisationnelle est obligatoire.']);
        }

        $unit = OrganizationUnit::query()->with('type')->find($payload['organization_unit_id']);
        if (! $unit || $unit->status !== 'active') {
            throw ValidationException::withMessages([
                'organization_unit_id' => 'La structure doit exister et être active.',
            ]);
        }

        if ($payload['position_id']) {
            $position = Position::query()->find($payload['position_id']);
            if (! $position || ! $position->is_active) {
                throw ValidationException::withMessages(['position_id' => 'Le poste doit exister et être actif.']);
            }
        }

        if ($payload['supervisor_id'] && ! User::query()->where('id', $payload['supervisor_id'])->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['supervisor_id' => 'Le responsable hiérarchique doit être un utilisateur actif.']);
        }

        if ($payload['end_date'] && Carbon::parse($payload['end_date'])->lt(Carbon::parse($payload['start_date']))) {
            throw ValidationException::withMessages(['end_date' => 'La date de fin doit être postérieure à la date de début.']);
        }

        $this->hierarchy->assertHierarchyConsistency(
            $payload['department_id'],
            $payload['direction_id'],
            $payload['service_id'],
            $payload['organization_unit_id'],
        );
    }

    private function assertNoDuplicateActive(
        string $userId,
        string $organizationUnitId,
        ?string $positionId,
        ?string $exceptId = null,
    ): void {
        $query = UserAssignment::query()
            ->where('user_id', $userId)
            ->where('organization_unit_id', $organizationUnitId)
            ->where('status', UserAssignmentStatus::Active->value)
            ->when($positionId, fn ($q) => $q->where('position_id', $positionId), fn ($q) => $q->whereNull('position_id'));

        if ($exceptId) {
            $query->where('id', '!=', $exceptId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'organization_unit_id' => 'Une affectation active identique existe déjà pour cet utilisateur.',
            ]);
        }
    }

    private function assertPositionMatchesUnit(?Position $position, OrganizationUnit $unit): void
    {
        if (! $position || ! $position->org_unit_type) {
            return;
        }

        $unitType = $unit->type?->code;
        $allowed = match ($position->org_unit_type) {
            'service' => ['service', 'composante'],
            'direction' => ['direction', 'cabinet', 'structure_rattachee', 'etat_major', 'centre_regional'],
            'department' => ['dept_institutionnel', 'dept_appui', 'dept_technique'],
            default => null,
        };

        if ($allowed && ! in_array($unitType, $allowed, true)) {
            throw ValidationException::withMessages([
                'position_id' => 'Le poste sélectionné n\'est pas compatible avec le niveau de la structure.',
            ]);
        }
    }

    private function demoteOtherPrimaries(string $userId, string $startDate, ?string $exceptId = null): void
    {
        UserAssignment::query()
            ->where('user_id', $userId)
            ->where('is_primary', true)
            ->where('status', UserAssignmentStatus::Active->value)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->update(['is_primary' => false]);
    }

    private function closePreviousTitularOnPost(?Position $position, OrganizationUnit $unit, string $startDate): void
    {
        if (! $position) {
            return;
        }

        UserAssignment::query()
            ->where('position_id', $position->id)
            ->where('organization_unit_id', $unit->id)
            ->where('is_primary', true)
            ->where('status', UserAssignmentStatus::Active->value)
            ->update([
                'status' => UserAssignmentStatus::Ended->value,
                'end_date' => Carbon::parse($startDate)->subDay()->toDateString(),
            ]);
    }

    /** @return array<string, mixed> */
    private function snapshot(UserAssignment $assignment): array
    {
        return $assignment->only([
            'user_id', 'organization_unit_id', 'position_id', 'start_date', 'end_date',
            'is_primary', 'status', 'reason', 'observations', 'supervisor_id', 'validated_by',
        ]);
    }

    private function nullableId(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }
}
