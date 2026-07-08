<?php

namespace App\Services\Security;

use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\UserAssignment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Affectation d'une personne (user) à un POSTE dans une STRUCTURE, avec attribution du rôle applicatif
 * (Lot 2). Applique les règles ORG-006 (un seul titulaire principal actif par poste et structure sur une
 * période — ORG-007 : affectations datées). Le lien personne↔poste↔structure porte la responsabilité ;
 * le rôle Spatie porte les habilitations. Le changement de titulaire n'altère jamais l'historique.
 */
class PositionAssignmentService
{
    public function __construct(private readonly RoleConflictService $conflicts) {}

    /**
     * @param  array<string, mixed>  $opts  start_date, end_date, is_primary, role_name
     */
    public function assign(User $user, string $positionCode, string $orgCode, array $opts = []): UserAssignment
    {
        $position = Position::query()->where('code', $positionCode)->firstOrFail();
        $unit = OrganizationUnit::query()->where('code', $orgCode)->where('status', 'active')->firstOrFail();

        $start = $opts['start_date'] ?? now()->toDateString();
        $isPrimary = (bool) ($opts['is_primary'] ?? true);
        $roleName = $opts['role_name'] ?? $position->default_role_code;

        // Lot 6 : une affectation ne peut conférer un rôle incompatible avec ceux déjà détenus (§29).
        if ($roleName) {
            $this->conflicts->assertAffectationAllowed($user, $roleName);
        }

        return DB::transaction(function () use ($user, $position, $unit, $start, $opts, $isPrimary, $roleName) {
            // ORG-006 : un seul titulaire principal actif par poste + structure. Les affectations
            // antérieures sont CLÔTURÉES (jamais supprimées), préservant l'historique.
            if ($isPrimary) {
                UserAssignment::query()
                    ->where('position_id', $position->id)
                    ->where('organization_unit_id', $unit->id)
                    ->where('is_primary', true)
                    ->where('status', 'active')
                    ->update(['status' => 'ended', 'end_date' => Carbon::parse($start)->subDay()->toDateString()]);
            }

            $assignment = UserAssignment::query()->create([
                'user_id' => $user->id,
                'organization_unit_id' => $unit->id,
                'position_id' => $position->id,
                'start_date' => $start,
                'end_date' => $opts['end_date'] ?? null,
                'is_primary' => $isPrimary,
                'status' => 'active',
            ]);

            if ($roleName) {
                $user->assignRole($roleName); // additif : ne retire pas les autres rôles
            }

            return $assignment;
        });
    }

    /** Clôture une affectation (fin de fonction) sans la supprimer. */
    public function end(UserAssignment $assignment, ?string $endDate = null): UserAssignment
    {
        if ($assignment->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'Cette affectation n\'est pas active.']);
        }

        $assignment->update(['status' => 'ended', 'end_date' => $endDate ?? now()->toDateString()]);

        return $assignment->fresh();
    }
}
