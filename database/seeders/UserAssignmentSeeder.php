<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\OrganizationVersion;
use App\Models\Position;
use App\Models\User;
use App\Models\UserAssignment;
use Illuminate\Database\Seeder;

class UserAssignmentSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'narcisse.odoua@ceeac.int')->first();
        if (! $admin) {
            return;
        }

        $exercise = Exercise::query()->where('status', 'open')->first();
        if (! $exercise) {
            return;
        }

        $version = OrganizationVersion::query()
            ->where('exercise_id', $exercise->id)
            ->where('status', 'active')
            ->first();

        if (! $version) {
            return;
        }

        $dsi = OrganizationUnit::query()->where('version_id', $version->id)->where('code', 'DSG-DSI')->first();
        $dir = Position::query()->where('code', 'DIR')->first();

        if ($dsi) {
            UserAssignment::query()->updateOrCreate(
                ['user_id' => $admin->id, 'organization_unit_id' => $dsi->id],
                [
                    'position_id' => $dir?->id,
                    'start_date' => now()->toDateString(),
                    'is_primary' => true,
                    'status' => 'active',
                ]
            );
        }
    }
}
