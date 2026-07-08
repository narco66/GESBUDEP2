<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CeeacRolesSeeder::class,
            ExerciseSeeder::class,
            CurrencySeeder::class,
            OrganizationSeeder::class,
            PositionTypeSeeder::class,
            PositionSeeder::class,
            CeeacPositionsSeeder::class,
            CostCenterSeeder::class,
            ApprovalLimitSeeder::class,
            NomenclatureSeeder::class,
            FundingSourceSeeder::class,
            PartnerSeeder::class,
            ThirdPartyCategorySeeder::class,
            RbmSeeder::class,
            PapSeeder::class,
            BudgetSeeder::class,
            AdminUserSeeder::class,
            UserAssignmentSeeder::class,
            DemoUsersSeeder::class,
            CeeacOperationalUsersSeeder::class,
            SpecialStructuresSeeder::class,
            WorkflowSeeder::class,
            DocumentTypeSeeder::class,
            WithholdingRateSeeder::class,
            OrdonnateurDelegationSeeder::class,
            PayerAccountSeeder::class,
            BankSignatorySeeder::class,
            SodConflictsSeeder::class,
            RoleIncompatibilitySeeder::class,
            ExpenditureChainSeeder::class,
            ExpenditureSettlementSeeder::class,
            DemoNeedsSeeder::class,
        ]);
    }
}
