<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE third_parties ALTER COLUMN country_code TYPE varchar(3)');
        } elseif ($driver === 'mysql') {
            DB::statement('ALTER TABLE third_parties MODIFY country_code varchar(3) NULL');
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE third_parties ALTER COLUMN country_code TYPE char(2)');
        } elseif ($driver === 'mysql') {
            DB::statement('ALTER TABLE third_parties MODIFY country_code char(2) NULL');
        }
    }
};
