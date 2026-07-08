<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_unit_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->string('label', 120);
            $table->unsignedSmallInteger('hierarchy_level')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('organization_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('status', 30)->default('draft');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamps();

            $table->unique(['exercise_id', 'version_no']);
        });

        Schema::create('organization_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('version_id')->constrained('organization_versions')->restrictOnDelete();
            $table->foreignUuid('type_id')->constrained('organization_unit_types')->restrictOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->string('code', 30);
            $table->string('label', 255);
            $table->string('short_label', 60)->nullable();
            $table->string('cost_center_code', 30)->nullable();
            $table->string('responsibility_center_code', 30)->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->unique(['version_id', 'code']);
            $table->index(['parent_id', 'type_id']);
        });

        Schema::table('organization_units', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('organization_units')->restrictOnDelete();
        });

        Schema::create('positions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->string('label', 120);
            $table->string('category', 60)->nullable();
            $table->unsignedSmallInteger('level')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('category');
        });

        Schema::create('user_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('organization_unit_id')->constrained('organization_units')->restrictOnDelete();
            $table->foreignUuid('position_id')->nullable()->constrained('positions')->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('delegations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delegator_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('delegate_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('role_id');
            $table->uuid('organization_unit_id')->nullable();
            $table->decimal('amount_limit', 20, 4)->nullable();
            $table->timestampTz('start_at');
            $table->timestampTz('end_at');
            $table->string('status', 30)->default('pending');
            $table->text('reason')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('sod_conflicts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('role_a_id');
            $table->unsignedBigInteger('role_b_id');
            $table->string('conflict_level', 30)->default('absolute');
            $table->jsonb('condition_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['role_a_id', 'role_b_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sod_conflicts');
        Schema::dropIfExists('delegations');
        Schema::dropIfExists('user_assignments');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('organization_units');
        Schema::dropIfExists('organization_versions');
        Schema::dropIfExists('organization_unit_types');
    }
};
