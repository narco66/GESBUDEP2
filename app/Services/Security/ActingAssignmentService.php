<?php

namespace App\Services\Security;

use App\Models\ActingAssignment;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Gestion des INTÉRIMS et SUPPLÉANCES (Lot 5). Une personne assure temporairement une fonction pour un
 * titulaire, sur une période datée, avec un rôle conféré. L'affectation du titulaire n'est jamais
 * modifiée ni supprimée ; la fin de mission clôt la prise de fonction (statut « ended »). Datées, non
 * rétroactives, journalisées.
 */
class ActingAssignmentService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Nomme un intérimaire ou un suppléant. $type = 'interim' | 'suppleance'.
     *
     * @param  array{titular_user_id?:string|null, position_id?:string|null, organization_unit_id?:string|null, role_name?:string|null, start_date?:string|null, end_date?:string|null, reason?:string|null, created_by?:string|null}  $opts
     */
    public function appoint(User $actingUser, string $type, array $opts = []): ActingAssignment
    {
        if (! in_array($type, ['interim', 'suppleance'], true)) {
            throw ValidationException::withMessages(['acting' => 'Type de prise de fonction invalide.']);
        }

        $start = $opts['start_date'] ?? now()->toDateString();
        if (Carbon::parse($start)->startOfDay()->lt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                'acting' => 'Une prise de fonction ne peut pas prendre effet dans le passé (non rétroactive).',
            ]);
        }

        $acting = ActingAssignment::query()->create([
            'acting_user_id' => $actingUser->id,
            'titular_user_id' => $opts['titular_user_id'] ?? null,
            'position_id' => $opts['position_id'] ?? null,
            'organization_unit_id' => $opts['organization_unit_id'] ?? null,
            'role_name' => $opts['role_name'] ?? null,
            'type' => $type,
            'start_date' => $start,
            'end_date' => $opts['end_date'] ?? null,
            'status' => 'active',
            'reason' => $opts['reason'] ?? null,
            'created_by' => $opts['created_by'] ?? null,
        ]);

        $this->audit->log('acting.appointed', $acting, null, [
            'acting_user_id' => $actingUser->id,
            'type' => $type,
            'role' => $opts['role_name'] ?? null,
            'start_date' => $start,
            'end_date' => $opts['end_date'] ?? null,
        ]);

        return $acting;
    }

    /** Clôt une prise de fonction (fin de mission), sans la supprimer. */
    public function end(ActingAssignment $acting, ?string $endDate = null): ActingAssignment
    {
        if ($acting->status !== 'active') {
            throw ValidationException::withMessages(['acting' => 'Cette prise de fonction n\'est pas active.']);
        }

        $before = $acting->only(['status', 'end_date']);
        $acting->update(['status' => 'ended', 'end_date' => $endDate ?? now()->toDateString()]);

        $this->audit->log('acting.ended', $acting, $before, $acting->only(['status', 'end_date']));

        return $acting->fresh();
    }

    /**
     * Prises de fonction actives de $user à une date donnée.
     *
     * @return Collection<int, ActingAssignment>
     */
    public function activeFor(User $user, ?string $day = null): Collection
    {
        $day = $day ?? now()->toDateString();

        return ActingAssignment::query()
            ->activeOn($day)
            ->where('acting_user_id', $user->id)
            ->get();
    }

    /**
     * Rôles conférés à $user par intérim/suppléance active à une date donnée.
     *
     * @return array<int, string>
     */
    public function effectiveRolesFor(User $user, ?string $day = null): array
    {
        return $this->activeFor($user, $day)
            ->pluck('role_name')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
