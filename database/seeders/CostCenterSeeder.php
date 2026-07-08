<?php

namespace Database\Seeders;

use App\Models\CostCenter;
use App\Models\OrganizationUnit;
use Illuminate\Database\Seeder;

/**
 * Centres de coût CEEAC — Lot 2. Crée une entité centre de coût pour les structures budgétairement
 * significatives (départements, directions d'appui, filières Budget/Contrôle financier/Comptabilité),
 * rattachée à l'unité organisationnelle. Idempotent.
 */
class CostCenterSeeder extends Seeder
{
    /** Structures dotées d'un centre de coût dédié. */
    private const STRUCTURES = [
        'DPRES', 'DVPRES', 'DSG', 'DAPPS', 'DMCAEMF', 'DENRADR', 'DATI', 'DPGDHS',
        'DSG-DPPB', 'DSG-DPPB-SB', 'DPRES-CFC', 'DPRES-ACC', 'DPRES-ACC-SRT',
    ];

    public function run(): void
    {
        foreach (self::STRUCTURES as $code) {
            $unit = OrganizationUnit::query()->where('code', $code)->where('status', 'active')->first();
            if (! $unit) {
                continue;
            }

            CostCenter::query()->updateOrCreate(
                ['code' => 'CC-'.$code],
                ['label' => 'Centre de coût — '.$unit->label, 'organization_unit_id' => $unit->id, 'status' => 'active'],
            );
        }
    }
}
