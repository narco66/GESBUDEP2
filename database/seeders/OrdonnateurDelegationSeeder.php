<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Exercise;
use App\Models\OrdonnateurDelegation;
use App\Models\OrganizationUnit;
use App\Models\OrganizationVersion;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Référentiel de délégations d'ordonnateur pour la démonstration : donne à l'ordonnateur une
 * délégation active couvrant l'ensemble de l'organisation (structure racine → tous services
 * subordonnés), avec un plafond par mandat. Permet de dérouler la signature des mandats de bout en
 * bout. Idempotent (updateOrCreate par référence). Valeurs indicatives, à ajuster par l'admin.
 */
class OrdonnateurDelegationSeeder extends Seeder
{
    public function run(): void
    {
        $ordonnateur = User::query()->where('username', 'ordonnateur')->first();
        if (! $ordonnateur) {
            return;
        }

        $exercise = Exercise::query()->where('status', 'open')->first();
        $version = $exercise
            ? OrganizationVersion::query()->where('exercise_id', $exercise->id)->where('status', 'active')->first()
            : null;

        // Structure racine de la version active : sa couverture s'étend à tous les services subordonnés.
        $root = $version
            ? OrganizationUnit::query()->where('version_id', $version->id)->whereNull('parent_id')->orderBy('code')->first()
            : null;

        $currency = Currency::query()->where('code', 'XAF')->first();

        OrdonnateurDelegation::query()->updateOrCreate(
            ['reference' => 'DEL-'.($exercise?->fiscal_year ?? date('Y')).'-0001'],
            [
                'user_id' => $ordonnateur->id,
                'deputy_user_id' => null,
                'organization_unit_id' => $root?->id,     // null → périmètre global
                'ceiling_amount' => 1_000_000_000,        // 1 Md XAF / mandat
                'currency_id' => $currency?->id,
                'decision_reference' => 'Décision SG/CEEAC portant délégation d\'ordonnancement',
                'valid_from' => ($exercise?->fiscal_year ?? date('Y')).'-01-01',
                'valid_until' => null,
                'status' => 'active',
                'notes' => 'Délégation de démonstration (à ajuster par l\'administrateur fonctionnel).',
                'created_by' => $ordonnateur->id,
            ],
        );
    }
}
