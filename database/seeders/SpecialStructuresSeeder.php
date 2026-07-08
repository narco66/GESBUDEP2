<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\OrganizationUnitType;
use App\Models\OrganizationVersion;
use App\Models\User;
use App\Services\Security\PositionAssignmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Structures organisationnelles complémentaires (Bureau de Liaison démo, Représentation démo,
 * Direction du Cabinet VP) et comptes opérationnels pour les circuits spécifiques ACC / CFC / AI /
 * BL / REP / Présidence / Vice-Présidence.
 */
class SpecialStructuresSeeder extends Seeder
{
    private const PASSWORD = 'GESBUDEP2026!';

    public function run(): void
    {
        $version = OrganizationVersion::query()
            ->where('exercise_id', Exercise::current()?->id)
            ->where('status', 'active')
            ->first();
        if (! $version) {
            return;
        }

        $types = OrganizationUnitType::query()->pluck('id', 'code');
        $assigner = app(PositionAssignmentService::class);

        $blRoot = OrganizationUnit::query()->where('code', 'DPRES-BL')->where('version_id', $version->id)->first();
        if ($blRoot) {
            $bureau = OrganizationUnit::query()->updateOrCreate(
                ['version_id' => $version->id, 'code' => 'DPRES-BL-DEMO'],
                [
                    'type_id' => $types['structure_rattachee'],
                    'parent_id' => $blRoot->id,
                    'label' => 'Bureau de Liaison (démo)',
                    'short_label' => 'BL-DEMO',
                    'status' => 'active',
                ],
            );
            OrganizationUnit::query()->updateOrCreate(
                ['version_id' => $version->id, 'code' => 'DPRES-BL-DEMO-S1'],
                [
                    'type_id' => $types['service'],
                    'parent_id' => $bureau->id,
                    'label' => 'Service administratif BL démo',
                    'short_label' => 'SADM',
                    'status' => 'active',
                ],
            );
        }

        $crcgre = OrganizationUnit::query()->where('code', 'DENRADR-CRCGRE')->where('version_id', $version->id)->first();
        if ($crcgre) {
            OrganizationUnit::query()->updateOrCreate(
                ['version_id' => $version->id, 'code' => 'DENRADR-CRCGRE-S1'],
                [
                    'type_id' => $types['service'],
                    'parent_id' => $crcgre->id,
                    'label' => 'Service Représentation démo',
                    'short_label' => 'SREP',
                    'status' => 'active',
                ],
            );
        }

        $vpCab = OrganizationUnit::query()->where('code', 'DVPRES-CAB')->where('version_id', $version->id)->first();
        if ($vpCab && ! OrganizationUnit::query()->where('code', 'DVPRES-CAB-DIRCAB')->exists()) {
            OrganizationUnit::query()->updateOrCreate(
                ['version_id' => $version->id, 'code' => 'DVPRES-CAB-DIRCAB'],
                [
                    'type_id' => $types['direction'],
                    'parent_id' => $vpCab->id,
                    'label' => 'Direction du Cabinet de la Vice-Présidence',
                    'short_label' => 'DIRCAB VP',
                    'status' => 'active',
                ],
            );
        }

        $users = [
            ['acc.expert', 'Expert ACC', 'acc.expert@ceeac.int', 'comptable-ceeac', 'PST-COMPTABLE', 'DPRES-ACC-SCPT'],
            ['acc.chef', 'Chef SCPT ACC', 'acc.chef@ceeac.int', 'chef-service-comptabilite', 'PST-CS-COMPTA', 'DPRES-ACC-SCPT'],
            ['acc.agent', 'Agent Comptable ACC', 'acc.agent@ceeac.int', 'agent-comptable', 'PST-AGENT-COMPTABLE', 'DPRES-ACC'],
            ['cfc.expert', 'Expert CFC', 'cfc.expert@ceeac.int', 'expert-controle-financier', 'PST-EXPERT-CF', 'DPRES-CFC-SCF'],
            ['cfc.chef', 'Chef SCF CFC', 'cfc.chef@ceeac.int', 'chef-service-controle-financier', 'PST-CS-CF', 'DPRES-CFC-SCF'],
            ['cfc.ctrl', 'Contrôleur Financier', 'cfc.ctrl@ceeac.int', 'controleur-financier', 'PST-CF', 'DPRES-CFC'],
            ['ai.expert', 'Expert AI', 'ai.expert@ceeac.int', 'expert-audit-interne', 'PST-EXPERT', 'DPRES-AI-SAI'],
            ['ai.chef', 'Chef SAI AI', 'ai.chef@ceeac.int', 'chef-service-audit-interne', 'PST-CHEF-SERVICE', 'DPRES-AI-SAI'],
            ['ai.auditeur', 'Auditeur Interne', 'ai.auditeur@ceeac.int', 'auditeur-interne', 'PST-AUDITEUR-INTERNE', 'DPRES-AI'],
            ['bl.expert', 'Expert BL', 'bl.expert@ceeac.int', 'expert', 'PST-EXPERT', 'DPRES-BL-DEMO-S1'],
            ['bl.chef', 'Chef Service BL', 'bl.chef@ceeac.int', 'chef-de-service', 'PST-CHEF-SERVICE', 'DPRES-BL-DEMO-S1'],
            ['bl.structure', 'Chef Bureau BL', 'bl.structure@ceeac.int', 'chef-de-structure', 'PST-CHEF-STRUCTURE', 'DPRES-BL-DEMO'],
            ['rep.expert', 'Expert REP', 'rep.expert@ceeac.int', 'expert', 'PST-EXPERT', 'DENRADR-CRCGRE-S1'],
            ['rep.chef', 'Chef Service REP', 'rep.chef@ceeac.int', 'chef-de-service', 'PST-CHEF-SERVICE', 'DENRADR-CRCGRE-S1'],
            ['rep.structure', 'Chef Représentation', 'rep.structure@ceeac.int', 'chef-de-structure', 'PST-CHEF-STRUCTURE', 'DENRADR-CRCGRE'],
            ['pres.expert', 'Expert Courrier Présidence', 'pres.expert@ceeac.int', 'expert', 'PST-EXPERT', 'DPRES-CAB-SCOUR'],
            ['pres.chef', 'Chef Courrier Présidence', 'pres.chef@ceeac.int', 'chef-de-service', 'PST-CHEF-SERVICE', 'DPRES-CAB-SCOUR'],
            ['pres.expert.cons', 'Expert Conseillers Présidence', 'pres.expert.cons@ceeac.int', 'expert', 'PST-EXPERT', 'DPRES-CAB-CONS'],
            ['pres.conseiller', 'Conseiller Président', 'pres.conseiller@ceeac.int', 'conseiller', 'PST-CONSEILLER', 'DPRES-CAB-CONS'],
            ['pres.dircab', 'Directeur Cabinet Président', 'pres.dircab@ceeac.int', 'directeur-cabinet', 'PST-DIR-CABINET', 'DPRES-CAB-DIRCAB'],
            ['vp.expert', 'Expert Cabinet VP', 'vp.expert@ceeac.int', 'expert', 'PST-EXPERT', 'DVPRES-CAB-CE'],
            ['vp.charge', 'Chargé d\'Études VP', 'vp.charge@ceeac.int', 'charge-etudes', 'PST-CHARGE-ETUDES', 'DVPRES-CAB-CE'],
            ['vp.dircab', 'Directeur Cabinet VP', 'vp.dircab@ceeac.int', 'directeur-cabinet', 'PST-DIR-CABINET', 'DVPRES-CAB-DIRCAB'],
        ];

        foreach ($users as [$username, $name, $email, $role, $positionCode, $orgCode]) {
            if (! OrganizationUnit::query()->where('code', $orgCode)->exists()) {
                continue;
            }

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

            if (! $user->hasRole($role)) {
                $user->syncRoles([$role]);
            }

            $hasActiveOnOrg = $user->assignments()
                ->where('status', 'active')
                ->whereHas('organizationUnit', fn ($q) => $q->where('code', $orgCode))
                ->exists();

            if (! $hasActiveOnOrg) {
                $assigner->assign($user, $positionCode, $orgCode, ['role_name' => $role]);
            }
        }
    }
}
