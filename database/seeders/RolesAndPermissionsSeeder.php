<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'dashboard.view', 'dashboard.executive.view',
            'exercises.manage', 'organization.view', 'organization.manage',
            'nomenclature.view', 'nomenclature.manage',
            'funding_sources.view', 'funding_sources.manage',
            'partners.view', 'partners.manage',
            'tiers.view', 'tiers.view-all', 'tiers.create', 'tiers.update', 'tiers.qualify', 'tiers.validate',
            'tiers.suspend', 'tiers.block', 'tiers.archive', 'tiers.restore', 'tiers.merge',
            'tiers.bank-account.create', 'tiers.bank-account.update', 'tiers.bank-account.validate',
            'tiers.documents.manage', 'tiers.risk.manage', 'tiers.export', 'tiers.audit.view',
            'pap.view', 'pap.manage', 'rbm.view', 'indicators.view',
            'budget.view', 'budget.manage',
            'needs.view', 'needs.create', 'needs.update', 'needs.validate',
            'needs.delete-draft', 'needs.update-others-draft',
            // Couche de MODIFICATION des expressions de besoins (préfixe needs.* conservé)
            'needs.return-for-correction', 'needs.request-complement', 'needs.correct-returned', 'needs.resubmit',
            'needs.update-administrative', 'needs.update-financial', 'needs.update-budget', 'needs.update-pap-link',
            'needs.request-revision', 'needs.authorize-revision', 'needs.create-supplement', 'needs.reduce',
            'needs.request-cancellation', 'needs.cancel', 'needs.reopen', 'needs.restore-version',
            'needs.compare-versions', 'needs.audit.view',
            'commitments.view', 'commitments.create', 'commitments.reserve',
            'commitments.legal', 'commitments.account', 'commitments.validate',
            'liquidations.view', 'liquidations.create', 'liquidations.validate',
            'liquidations.receive', 'liquidations.certify-service', 'liquidations.register-invoice', 'liquidations.rectify', 'liquidations.print',
            'payment_orders.view', 'payment_orders.create', 'payment_orders.validate', 'payment_orders.take_charge',
            'payments.view', 'payments.create', 'payments.validate', 'payments.reconcile',
            'reports.view', 'reports.export', 'reports.schedule',
            'reports.generate', 'reports.validate', 'reports.download', 'reports.audit',
            // Module transversal « Suivi, Rapprochement & Reporting »
            'monitoring.view', 'monitoring.view-all', 'monitoring.budget', 'monitoring.pap',
            'monitoring.contracts', 'monitoring.suppliers', 'monitoring.audit.view',
            'reconciliation.view', 'reconciliation.create', 'reconciliation.validate', 'reconciliation.reopen',
            'anomaly.view', 'anomaly.assign', 'anomaly.resolve',
            'alert.configure', 'action-plan.manage',
            'administration.view', 'users.manage', 'roles.manage',
            'imports.view', 'imports.manage',
            'audit.view',
            'workflow.view',
            'documents.view', 'documents.upload', 'documents.manage',
            'commitments.print',
            'api.tokens.manage',
            'login_logs.view', 'delegations.manage',
            'assignments.manage', 'assignments.view', 'assignments.view-own',
            'assignments.view-service', 'assignments.view-direction',
            'assignments.create', 'assignments.update', 'assignments.end',
            'assignments.suspend', 'assignments.set-primary', 'assignments.export',
            'assignments.audit.view',
            'performance.manage',
            'integrations.view', 'integrations.manage',
            'bi.view',
            'bank.connector.manage',
            'erp.manage', 'erp.sync',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $roles = [
            'administrateur' => $permissions,
            'administrateur_fonctionnel' => array_filter($permissions, fn ($p) => ! str_contains($p, 'payments.reconcile')),
            'initiateur' => ['dashboard.view', 'needs.view', 'needs.create', 'needs.update', 'needs.delete-draft', 'documents.view', 'documents.upload', 'needs.correct-returned', 'needs.resubmit', 'needs.update-administrative', 'needs.request-revision', 'needs.request-cancellation', 'needs.create-supplement', 'needs.compare-versions', 'assignments.view-own'],
            'gestionnaire_credits' => ['dashboard.view', 'budget.view', 'commitments.view', 'commitments.create', 'commitments.reserve', 'workflow.view', 'documents.view', 'documents.upload', 'tiers.view', 'tiers.create', 'tiers.update', 'tiers.qualify', 'tiers.documents.manage', 'tiers.export', 'monitoring.view', 'monitoring.budget'],
            'controleur_financier' => ['dashboard.view', 'budget.view', 'needs.view', 'needs.update-others-draft', 'commitments.view', 'commitments.legal', 'commitments.account', 'commitments.validate', 'liquidations.view', 'liquidations.validate', 'liquidations.receive', 'liquidations.certify-service', 'liquidations.rectify', 'liquidations.print', 'tiers.view', 'tiers.view-all', 'tiers.validate', 'tiers.suspend', 'tiers.block', 'tiers.merge', 'tiers.bank-account.validate', 'tiers.risk.manage', 'monitoring.view', 'monitoring.budget', 'reconciliation.view', 'anomaly.view', 'anomaly.assign', 'anomaly.resolve', 'action-plan.manage', 'reports.view', 'documents.view', 'needs.return-for-correction', 'needs.request-complement', 'needs.update-financial', 'needs.update-budget', 'needs.update-pap-link', 'needs.authorize-revision', 'needs.reduce', 'needs.cancel', 'needs.reopen', 'needs.restore-version', 'needs.compare-versions', 'needs.audit.view'],
            'liquidateur' => ['dashboard.view', 'commitments.view', 'liquidations.view', 'liquidations.create', 'liquidations.receive', 'liquidations.register-invoice', 'liquidations.print', 'tiers.view', 'documents.view'],
            'ordonnateur' => ['dashboard.view', 'liquidations.view', 'payment_orders.view', 'payment_orders.create', 'payment_orders.validate', 'tiers.view', 'monitoring.view', 'documents.view'],
            'comptable' => ['dashboard.view', 'payment_orders.view', 'payment_orders.take_charge', 'payments.view', 'payments.create', 'payments.validate', 'payments.reconcile', 'tiers.view', 'tiers.view-all', 'tiers.bank-account.validate', 'monitoring.view', 'reconciliation.view', 'reconciliation.create', 'reconciliation.validate', 'reconciliation.reopen', 'anomaly.view', 'documents.view'],
            'auditeur' => ['dashboard.view', 'audit.view', 'reports.view', 'reports.audit', 'reports.download', 'workflow.view', 'documents.view', 'monitoring.view', 'monitoring.view-all', 'monitoring.audit.view', 'reconciliation.view', 'anomaly.view', 'needs.compare-versions', 'needs.audit.view'],
            'decideur' => ['dashboard.view', 'dashboard.executive.view', 'reports.view', 'reports.export', 'reports.generate', 'reports.download', 'workflow.view', 'bi.view', 'monitoring.view', 'monitoring.view-all', 'documents.view', 'needs.authorize-revision', 'needs.reopen', 'needs.compare-versions'],
            'responsable_se' => ['dashboard.view', 'pap.view', 'rbm.view', 'indicators.view', 'performance.manage', 'reports.view', 'monitoring.view', 'monitoring.pap', 'documents.view', 'needs.update-pap-link', 'needs.compare-versions'],
            'consultant' => ['dashboard.view', 'needs.view', 'commitments.view', 'budget.view', 'reports.view', 'documents.view', 'monitoring.view', 'needs.compare-versions'],
        ];

        foreach ($roles as $roleName => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($rolePermissions);
        }
    }
}
