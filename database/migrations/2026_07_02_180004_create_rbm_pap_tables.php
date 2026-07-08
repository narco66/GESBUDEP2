<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rbm_node_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->string('label', 120);
            $table->unsignedSmallInteger('level_no');
            $table->jsonb('allowed_parent_types')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('rbm_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('status', 30)->default('draft');
            $table->date('effective_from');
            $table->uuid('approved_by')->nullable();
            $table->timestamps();

            $table->unique(['exercise_id', 'version_no']);
        });

        Schema::create('rbm_nodes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('version_id')->constrained('rbm_versions')->restrictOnDelete();
            $table->foreignUuid('node_type_id')->constrained('rbm_node_types')->restrictOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->foreignUuid('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->string('code', 30);
            $table->string('label', 255);
            $table->text('description')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->unique(['version_id', 'code']);
            $table->index(['parent_id', 'node_type_id']);
        });

        Schema::table('rbm_nodes', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('rbm_nodes')->restrictOnDelete();
        });

        Schema::create('measurement_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->string('label', 120);
            $table->string('symbol', 20)->nullable();
            $table->unsignedTinyInteger('decimals')->default(2);
            $table->timestamps();
        });

        Schema::create('indicator_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->string('label', 120);
            $table->string('aggregation_method', 30)->nullable();
            $table->string('direction', 20)->default('up');
            $table->timestamps();
        });

        Schema::create('indicators', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('rbm_node_id')->constrained('rbm_nodes')->restrictOnDelete();
            $table->foreignUuid('indicator_type_id')->constrained('indicator_types')->restrictOnDelete();
            $table->foreignUuid('unit_id')->nullable()->constrained('measurement_units')->nullOnDelete();
            $table->string('code', 30);
            $table->string('label', 255);
            $table->text('formula')->nullable();
            $table->decimal('baseline_value', 20, 4)->nullable();
            $table->string('data_frequency', 30)->nullable();
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->unique(['rbm_node_id', 'code']);
        });

        Schema::create('annual_performance_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('label', 255);
            $table->string('status', 30)->default('draft');
            $table->uuid('current_version_id')->nullable();
            $table->timestamps();

            $table->unique(['exercise_id', 'code']);
        });

        Schema::create('pap_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('pap_id')->constrained('annual_performance_plans')->restrictOnDelete();
            $table->foreignUuid('rbm_version_id')->constrained('rbm_versions')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('status', 30)->default('draft');
            $table->timestampTz('approved_at')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamps();

            $table->unique(['pap_id', 'version_no']);
        });

        Schema::create('pap_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('pap_version_id')->constrained('pap_versions')->restrictOnDelete();
            $table->foreignUuid('rbm_node_id')->constrained('rbm_nodes')->restrictOnDelete();
            $table->foreignUuid('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->uuid('responsible_user_id')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('planned_cost', 20, 4)->default(0);
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->unique(['pap_version_id', 'rbm_node_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pap_items');
        Schema::dropIfExists('pap_versions');
        Schema::dropIfExists('annual_performance_plans');
        Schema::dropIfExists('indicators');
        Schema::dropIfExists('indicator_types');
        Schema::dropIfExists('measurement_units');
        Schema::dropIfExists('rbm_nodes');
        Schema::dropIfExists('rbm_versions');
        Schema::dropIfExists('rbm_node_types');
    }
};
