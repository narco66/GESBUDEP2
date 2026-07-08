<?php

namespace Database\Seeders;

use App\Models\Position;
use Illuminate\Database\Seeder;

class PositionSeeder extends Seeder
{
    public function run(): void
    {
        $positions = [
            ['code' => 'DIR', 'label' => 'Directeur', 'category' => 'direction', 'level' => 1],
            ['code' => 'CD', 'label' => 'Chef de département', 'category' => 'management', 'level' => 2],
            ['code' => 'CF', 'label' => 'Contrôleur financier', 'category' => 'finance', 'level' => 3],
            ['code' => 'GC', 'label' => 'Gestionnaire de crédits', 'category' => 'finance', 'level' => 3],
            ['code' => 'INIT', 'label' => 'Initiateur', 'category' => 'operational', 'level' => 4],
        ];

        foreach ($positions as $pos) {
            Position::query()->updateOrCreate(['code' => $pos['code']], $pos);
        }
    }
}
