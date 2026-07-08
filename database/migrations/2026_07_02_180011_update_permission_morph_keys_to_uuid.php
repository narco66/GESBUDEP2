<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE model_has_permissions ALTER COLUMN model_id TYPE uuid USING model_id::uuid');
            DB::statement('ALTER TABLE model_has_roles ALTER COLUMN model_id TYPE uuid USING model_id::uuid');
        } elseif ($driver === 'mysql') {
            DB::statement('ALTER TABLE model_has_permissions MODIFY model_id varchar(36) NOT NULL');
            DB::statement('ALTER TABLE model_has_roles MODIFY model_id varchar(36) NOT NULL');
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE model_has_permissions ALTER COLUMN model_id TYPE varchar(36) USING model_id::varchar');
            DB::statement('ALTER TABLE model_has_roles ALTER COLUMN model_id TYPE varchar(36) USING model_id::varchar');
        } elseif ($driver === 'mysql') {
            DB::statement('ALTER TABLE model_has_permissions MODIFY model_id varchar(36) NOT NULL');
            DB::statement('ALTER TABLE model_has_roles MODIFY model_id varchar(36) NOT NULL');
        }
    }
};
