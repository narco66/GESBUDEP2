<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('needs', function (Blueprint $table) {
            $table->foreignUuid('assigned_n1_user_id')->nullable()->after('validated_by')->constrained('users')->nullOnDelete();
            $table->foreignUuid('assigned_n2_user_id')->nullable()->after('assigned_n1_user_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('delegations', function (Blueprint $table) {
            $table->string('validation_level', 10)->nullable()->after('organization_unit_id');
        });

        Schema::create('need_validation_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('need_id')->constrained('needs')->cascadeOnDelete();
            $table->string('level', 5);
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('decision', 40);
            $table->string('authorization_mode', 30);
            $table->foreignUuid('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->foreignUuid('position_id')->nullable()->constrained('positions')->nullOnDelete();
            $table->foreignUuid('delegator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('acting_for_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('delegation_id')->nullable()->constrained('delegations')->nullOnDelete();
            $table->text('observations')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('validated_at');
            $table->timestamps();

            $table->index(['need_id', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('need_validation_logs');

        Schema::table('delegations', function (Blueprint $table) {
            $table->dropColumn('validation_level');
        });

        Schema::table('needs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_n2_user_id');
            $table->dropConstrainedForeignId('assigned_n1_user_id');
        });
    }
};
