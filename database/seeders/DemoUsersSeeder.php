<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\OrganizationVersion;
use App\Models\User;
use App\Models\UserAssignment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Jeu complet d'utilisateurs de démonstration — un compte par rôle métier, afin de dérouler
 * toute la chaîne de la dépense avec une séparation des fonctions effective.
 *
 * Les rôles OPÉRATIONNELS (non globaux) sont rattachés à un périmètre organisationnel : le
 * demandeur (initiateur) et le contrôleur financier partagent la même structure pour que le
 * circuit besoin → validation fonctionne ; un second initiateur est rattaché à une AUTRE
 * structure pour illustrer l'isolation par périmètre. Les rôles globaux (administrateur
 * fonctionnel, auditeur, décideur) ne nécessitent pas de rattachement.
 *
 * Idempotent (updateOrCreate + syncRoles) : ré-exécutable sans doublon. Mot de passe commun :
 * « GESBUDEP2026! ».
 */
class DemoUsersSeeder extends Seeder
{
    private const PASSWORD = 'GESBUDEP2026!';

    public function run(): void
    {
        $exercise = Exercise::query()->where('status', 'open')->first();
        $version = $exercise
            ? OrganizationVersion::query()->where('exercise_id', $exercise->id)->where('status', 'active')->first()
            : null;

        $primaryUnit = $this->unit($version, 'DSG-DSI');
        $altUnit = $this->unit($version, 'DAPPS') ?? $this->unit($version, null, $primaryUnit?->id);

        // [username, nom affiché, e-mail, rôle, périmètre]
        $users = [
            ['admin.fonctionnel', 'Aline MBADINGA', 'aline.mbadinga@ceeac.int', 'administrateur_fonctionnel', null],
            ['initiateur', 'Jean-Paul NGUEMA', 'jeanpaul.nguema@ceeac.int', 'initiateur', $primaryUnit],
            ['initiateur.apps', 'Sylvie ONDO', 'sylvie.ondo@ceeac.int', 'initiateur', $altUnit],
            ['gestionnaire.credits', 'Patrick MOUANGA', 'patrick.mouanga@ceeac.int', 'gestionnaire_credits', $primaryUnit],
            ['controleur.financier', 'Chantal BONGO', 'chantal.bongo@ceeac.int', 'controleur_financier', $primaryUnit],
            ['liquidateur', 'Éric MABIKA', 'eric.mabika@ceeac.int', 'liquidateur', $primaryUnit],
            ['ordonnateur', 'Georges ATANGANA', 'georges.atangana@ceeac.int', 'ordonnateur', $primaryUnit],
            ['comptable', 'Marie NZE', 'marie.nze@ceeac.int', 'comptable', $primaryUnit],
            ['auditeur', 'Thomas ELLA', 'thomas.ella@ceeac.int', 'auditeur', null],
            ['decideur', 'Antoine DABIRA', 'antoine.dabira@ceeac.int', 'decideur', null],
            ['responsable.se', 'Fatou DIALLO', 'fatou.diallo@ceeac.int', 'responsable_se', $primaryUnit],
            ['consultant', 'Observateur Externe', 'observateur.externe@ceeac.int', 'consultant', $primaryUnit],
        ];

        foreach ($users as [$username, $name, $email, $role, $unit]) {
            $user = User::query()->updateOrCreate(
                ['email' => $email],
                [
                    'username' => $username,
                    'display_name' => $name,
                    'password' => Hash::make(self::PASSWORD),
                    'status' => 'active',
                    'email_verified_at' => now(),
                ],
            );

            $user->syncRoles([$role]);

            if ($unit) {
                UserAssignment::query()->updateOrCreate(
                    ['user_id' => $user->id, 'organization_unit_id' => $unit->id],
                    ['start_date' => now()->toDateString(), 'is_primary' => true, 'status' => 'active'],
                );
            }
        }
    }

    private function unit(?OrganizationVersion $version, ?string $code, ?string $excludeId = null): ?OrganizationUnit
    {
        if (! $version) {
            return null;
        }

        return OrganizationUnit::query()
            ->where('version_id', $version->id)
            ->when($code, fn ($q) => $q->where('code', $code))
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->orderBy('code')
            ->first();
    }
}
