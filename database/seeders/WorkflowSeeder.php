<?php

namespace Database\Seeders;

use App\Models\WorkflowModel;
use App\Models\WorkflowStep;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class WorkflowSeeder extends Seeder
{
    public function run(): void
    {
        $roles = Role::query()->pluck('id', 'name');

        $definitions = [
            'WF-NEED' => [
                'module' => 'M09',
                'operation_type' => 'need_validation',
                'steps' => [
                    ['code' => 'draft', 'label' => 'Brouillon', 'order' => 1, 'role' => 'initiateur'],
                    ['code' => 'submit', 'label' => 'Soumission', 'order' => 2, 'role' => 'initiateur', 'sla' => 24],
                    ['code' => 'review', 'label' => 'Revue hiérarchique (N1)', 'order' => 3, 'role' => 'chef-de-service', 'sla' => 48],
                    ['code' => 'approve', 'label' => 'Validation finale (N2)', 'order' => 4, 'role' => 'directeur', 'sla' => 48],
                ],
            ],
            'WF-COMMITMENT' => [
                'module' => 'M10',
                'operation_type' => 'commitment_flow',
                'steps' => [
                    ['code' => 'info_generales', 'label' => 'Informations générales', 'order' => 1, 'role' => 'gestionnaire_credits'],
                    ['code' => 'reservation', 'label' => 'Réservation budgétaire', 'order' => 2, 'role' => 'gestionnaire_credits', 'sla' => 24],
                    ['code' => 'juridique', 'label' => 'Engagement juridique', 'order' => 3, 'role' => 'controleur_financier'],
                    ['code' => 'comptable', 'label' => 'Engagement comptable', 'order' => 4, 'role' => 'controleur_financier'],
                    ['code' => 'validation', 'label' => 'Validation & certificat', 'order' => 5, 'role' => 'controleur_financier', 'sla' => 72],
                ],
            ],
            'WF-LIQUIDATION' => [
                'module' => 'M11',
                'operation_type' => 'liquidation_flow',
                'steps' => [
                    ['code' => 'service_done', 'label' => 'Service fait', 'order' => 1, 'role' => 'liquidateur'],
                    ['code' => 'validate', 'label' => 'Contrôle & validation', 'order' => 2, 'role' => 'controleur_financier', 'sla' => 48],
                ],
            ],
            'WF-PAYMENT-ORDER' => [
                'module' => 'M12',
                'operation_type' => 'payment_order_flow',
                'steps' => [
                    ['code' => 'draft', 'label' => 'Brouillon', 'order' => 1, 'role' => 'ordonnateur'],
                    ['code' => 'emit', 'label' => 'Émission ordre de paiement', 'order' => 2, 'role' => 'ordonnateur', 'sla' => 24],
                ],
            ],
        ];

        foreach ($definitions as $code => $def) {
            $model = WorkflowModel::query()->updateOrCreate(
                ['code' => $code, 'version_no' => 1],
                [
                    'module' => $def['module'],
                    'operation_type' => $def['operation_type'],
                    'status' => 'active',
                    'effective_from' => now()->toDateString(),
                ]
            );

            foreach ($def['steps'] as $step) {
                WorkflowStep::query()->updateOrCreate(
                    ['model_id' => $model->id, 'code' => $step['code']],
                    [
                        'label' => $step['label'],
                        'step_order' => $step['order'],
                        'step_type' => 'sequential',
                        'role_id' => $roles[$step['role']] ?? null,
                        'sla_hours' => $step['sla'] ?? null,
                    ]
                );
            }
        }
    }
}
