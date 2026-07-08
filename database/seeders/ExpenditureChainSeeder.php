<?php

namespace Database\Seeders;

use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\NeedLine;
use App\Models\OrganizationUnit;
use App\Models\OrganizationVersion;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedService;
use Illuminate\Database\Seeder;

class ExpenditureChainSeeder extends Seeder
{
    public function run(): void
    {
        $exercise = Exercise::current();
        $xaf = Currency::query()->where('code', 'XAF')->first();
        $admin = User::query()->where('username', 'nodoua')->first();

        if (! $exercise || ! $xaf || ! $admin) {
            return;
        }

        $suppliers = [
            ['code' => 'FOUR-001', 'legal_name' => 'SOTRAMIC Gabon SARL', 'type' => 'supplier', 'country_code' => 'GA'],
            ['code' => 'FOUR-002', 'legal_name' => 'Global Logistics Central Africa', 'type' => 'contractor', 'country_code' => 'CM'],
            ['code' => 'FOUR-003', 'legal_name' => 'Cabinet Juridique Libreville & Associés', 'type' => 'supplier', 'country_code' => 'GA'],
        ];

        foreach ($suppliers as $s) {
            ThirdParty::query()->updateOrCreate(
                ['code' => $s['code']],
                array_merge($s, ['status' => 'active', 'risk_level' => 'normal'])
            );
        }

        $orgVersion = OrganizationVersion::query()->where('exercise_id', $exercise->id)->where('status', 'active')->first();
        $deptApps = $orgVersion
            ? OrganizationUnit::query()->where('version_id', $orgVersion->id)->where('code', 'DAPPS')->first()
            : null;

        // Ligne budgétaire réelle dotée d'un crédit suffisant pour la chaîne de démonstration :
        // « Frais de mission » (61121) si présente, sinon la ligne au plus fort crédit révisé.
        $budgetLine = BudgetLine::query()->where('code', '61121')->first()
            ?? BudgetLine::query()
                ->leftJoin('budget_allocations', 'budget_allocations.budget_line_id', '=', 'budget_lines.id')
                ->orderByDesc('budget_allocations.revised_amount')
                ->select('budget_lines.*')
                ->first();

        if (! $deptApps || ! $budgetLine) {
            return;
        }

        $needService = app(NeedService::class);
        $commitmentService = app(CommitmentService::class);
        $supplier = ThirdParty::query()->where('code', 'FOUR-002')->first();

        // Besoin soumis (en attente validation)
        if (! Need::query()->where('reference', 'EB-2026-0001')->exists()) {
            $needService->create([
                'exercise_id' => $exercise->id,
                'reference' => 'EB-2026-0001',
                'organization_unit_id' => $deptApps->id,
                'budget_line_id' => $budgetLine->id,
                'subject' => 'Location véhicules tout terrain pour missions de médiation',
                'need_type' => 'services',
                'priority' => 'high',
                'justification' => 'Renforcement logistique des équipes APPS sur le terrain.',
                'currency_id' => $xaf->id,
                'lines' => [
                    ['item_type' => 'services', 'description' => 'Location 4x4 avec chauffeur (6 mois)', 'quantity' => 6, 'unit_price' => 2500000, 'estimated_amount' => 15000000],
                    ['item_type' => 'services', 'description' => 'Assurance et entretien véhicules', 'quantity' => 1, 'unit_price' => 3200000, 'estimated_amount' => 3200000],
                ],
            ], $admin->id);
            Need::query()->where('reference', 'EB-2026-0001')->update(['status' => 'submitted']);
        }

        // Besoin approuvé (prêt pour engagement)
        if (! Need::query()->where('reference', 'EB-2026-0002')->exists()) {
            $approved = $needService->create([
                'exercise_id' => $exercise->id,
                'reference' => 'EB-2026-0002',
                'organization_unit_id' => $deptApps->id,
                'budget_line_id' => $budgetLine->id,
                'subject' => 'Prestation logistique missions de médiation zone Est',
                'need_type' => 'services',
                'priority' => 'critical',
                'justification' => 'Déploiement urgent suite à la situation en Ituri.',
                'currency_id' => $xaf->id,
                'lines' => [
                    ['item_type' => 'services', 'description' => 'Hébergement et restauration équipes terrain', 'quantity' => 1, 'unit_price' => 8500000, 'estimated_amount' => 8500000],
                    ['item_type' => 'services', 'description' => 'Transport aérien et terrestre', 'quantity' => 1, 'unit_price' => 4200000, 'estimated_amount' => 4200000],
                ],
            ], $admin->id);
            $approved->update(['status' => 'approved']);
        }

        // Besoin brouillon
        if (! Need::query()->where('reference', 'EB-2026-0003')->exists()) {
            Need::query()->create([
                'exercise_id' => $exercise->id,
                'organization_unit_id' => $deptApps->id,
                'requester_id' => $admin->id,
                'budget_line_id' => $budgetLine->id,
                'reference' => 'EB-2026-0003',
                'need_type' => 'goods',
                'subject' => 'Acquisition équipements de communication sécurisée',
                'priority' => 'medium',
                'estimated_amount' => 5600000,
                'currency_id' => $xaf->id,
                'status' => 'draft',
                'created_by' => $admin->id,
            ]);
            $draft = Need::query()->where('reference', 'EB-2026-0003')->first();
            NeedLine::query()->create([
                'need_id' => $draft->id,
                'item_type' => 'goods',
                'description' => 'Radios HF cryptées (lot de 10)',
                'quantity' => 10,
                'unit_price' => 560000,
                'estimated_amount' => 5600000,
            ]);
        }

        // Engagement réservé (démo pipeline)
        $approvedNeed = Need::query()->where('reference', 'EB-2026-0002')->first();
        if ($approvedNeed && $supplier && ! Commitment::query()->where('reference', 'ENG-2026-0001')->exists()) {
            $commitment = $commitmentService->createFromNeed($approvedNeed, $supplier->id, $admin->id);
            $commitment->update(['reference' => 'ENG-2026-0001']);
            $commitmentService->reserveAll($commitment->fresh(), $admin->id);
        }
    }
}
