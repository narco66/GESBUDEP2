<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Models\Indicator;
use App\Models\IndicatorType;
use App\Models\MeasurementUnit;
use App\Models\OrganizationUnit;
use App\Models\OrganizationVersion;
use App\Models\RbmNode;
use App\Models\RbmNodeType;
use App\Models\RbmVersion;
use Illuminate\Database\Seeder;

class RbmSeeder extends Seeder
{
    public function run(): void
    {
        $exercise = Exercise::current();
        if (! $exercise) {
            return;
        }

        $types = [
            ['code' => 'impact', 'label' => 'Impact', 'level' => 1, 'parents' => null],
            ['code' => 'outcome', 'label' => 'Effet', 'level' => 2, 'parents' => ['impact']],
            ['code' => 'output', 'label' => 'Produit', 'level' => 3, 'parents' => ['outcome']],
            ['code' => 'activity', 'label' => 'Activité', 'level' => 4, 'parents' => ['output']],
        ];

        foreach ($types as $type) {
            RbmNodeType::query()->firstOrCreate(
                ['code' => $type['code']],
                [
                    'label' => $type['label'],
                    'level_no' => $type['level'],
                    'allowed_parent_types' => $type['parents'],
                    'is_active' => true,
                ]
            );
        }

        $version = RbmVersion::query()->firstOrCreate(
            ['exercise_id' => $exercise->id, 'version_no' => 1],
            ['status' => 'approved', 'effective_from' => $exercise->start_date]
        );

        $orgVersion = OrganizationVersion::query()
            ->where('exercise_id', $exercise->id)
            ->where('status', 'active')
            ->first();

        $dirApps = $orgVersion
            ? OrganizationUnit::query()->where('version_id', $orgVersion->id)->where('code', 'DAPPS')->first()
            : null;

        $impactType = RbmNodeType::query()->where('code', 'impact')->first();
        $outcomeType = RbmNodeType::query()->where('code', 'outcome')->first();
        $outputType = RbmNodeType::query()->where('code', 'output')->first();
        $activityType = RbmNodeType::query()->where('code', 'activity')->first();

        $impact = RbmNode::query()->firstOrCreate(
            ['version_id' => $version->id, 'code' => 'I-01'],
            [
                'node_type_id' => $impactType->id,
                'label' => 'Renforcement de la paix et de la sécurité en Afrique centrale',
                'description' => 'Impact stratégique du programme APPS',
                'status' => 'active',
            ]
        );

        $outcome = RbmNode::query()->firstOrCreate(
            ['version_id' => $version->id, 'code' => 'E-01'],
            [
                'node_type_id' => $outcomeType->id,
                'parent_id' => $impact->id,
                'organization_unit_id' => $dirApps?->id,
                'label' => 'Capacités de médiation et prévention des conflits renforcées',
                'status' => 'active',
            ]
        );

        $output = RbmNode::query()->firstOrCreate(
            ['version_id' => $version->id, 'code' => 'P-01'],
            [
                'node_type_id' => $outputType->id,
                'parent_id' => $outcome->id,
                'organization_unit_id' => $dirApps?->id,
                'label' => 'Missions de médiation déployées et opérationnelles',
                'status' => 'active',
            ]
        );

        $activities = [
            ['code' => 'A-01', 'label' => 'Organisation de sessions de formation des médiateurs'],
            ['code' => 'A-02', 'label' => 'Déploiement de missions de médiation sur le terrain'],
            ['code' => 'A-03', 'label' => 'Acquisition de matériel logistique pour les missions'],
        ];

        foreach ($activities as $act) {
            RbmNode::query()->firstOrCreate(
                ['version_id' => $version->id, 'code' => $act['code']],
                [
                    'node_type_id' => $activityType->id,
                    'parent_id' => $output->id,
                    'organization_unit_id' => $dirApps?->id,
                    'label' => $act['label'],
                    'status' => 'active',
                ]
            );
        }

        $percentType = IndicatorType::query()->firstOrCreate(
            ['code' => 'PERCENT'],
            ['label' => 'Pourcentage', 'aggregation_method' => 'avg', 'direction' => 'up']
        );

        $countType = IndicatorType::query()->firstOrCreate(
            ['code' => 'COUNT'],
            ['label' => 'Nombre', 'aggregation_method' => 'sum', 'direction' => 'up']
        );

        $unitPct = MeasurementUnit::query()->firstOrCreate(
            ['code' => 'PCT'],
            ['label' => 'Pourcentage', 'symbol' => '%', 'decimals' => 2]
        );

        $unitNb = MeasurementUnit::query()->firstOrCreate(
            ['code' => 'NB'],
            ['label' => 'Nombre', 'symbol' => 'u', 'decimals' => 0]
        );

        Indicator::query()->firstOrCreate(
            ['rbm_node_id' => $output->id, 'code' => 'IND-01'],
            [
                'indicator_type_id' => $countType->id,
                'unit_id' => $unitNb->id,
                'label' => 'Nombre de missions de médiation déployées',
                'baseline_value' => 2,
                'data_frequency' => 'quarterly',
                'status' => 'active',
            ]
        );

        Indicator::query()->firstOrCreate(
            ['rbm_node_id' => $outcome->id, 'code' => 'IND-02'],
            [
                'indicator_type_id' => $percentType->id,
                'unit_id' => $unitPct->id,
                'label' => 'Taux de résolution des conflits médiés',
                'baseline_value' => 65,
                'data_frequency' => 'annual',
                'status' => 'active',
            ]
        );
    }
}
