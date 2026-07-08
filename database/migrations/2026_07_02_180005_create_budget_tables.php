<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('label', 255);
            $table->string('status', 30)->default('draft');
            $table->uuid('current_version_id')->nullable();
            $table->timestamps();

            $table->unique(['exercise_id', 'code']);
        });

        Schema::create('budget_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('budget_id')->constrained('budgets')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('version_type', 30)->default('initial');
            $table->string('status', 30)->default('draft');
            $table->timestampTz('approved_at')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamps();

            $table->unique(['budget_id', 'version_no']);
        });

        Schema::create('budget_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('budget_version_id')->constrained('budget_versions')->restrictOnDelete();
            $table->foreignUuid('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->uuid('pap_item_id')->nullable();
            $table->foreignUuid('funding_source_id')->nullable()->constrained('funding_sources')->nullOnDelete();
            $table->uuid('economic_item_id')->nullable();
            $table->uuid('functional_item_id')->nullable();
            $table->uuid('program_item_id')->nullable();
            $table->string('code', 30);
            $table->string('label', 255);
            $table->foreignUuid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['budget_version_id', 'code']);
        });

        Schema::create('budget_allocations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('budget_line_id')->constrained('budget_lines')->restrictOnDelete();
            $table->decimal('original_amount', 20, 4)->default(0);
            $table->decimal('revised_amount', 20, 4)->default(0);
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->unique('budget_line_id');
        });

        Schema::create('budget_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->string('movement_type', 30);
            $table->string('reference', 60)->unique();
            $table->uuid('source_line_id')->nullable();
            $table->uuid('target_line_id')->nullable();
            $table->decimal('amount', 20, 4);
            $table->date('effective_date');
            $table->string('status', 30)->default('draft');
            $table->text('reason')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('budget_ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->foreignUuid('budget_line_id')->constrained('budget_lines')->restrictOnDelete();
            $table->string('entry_type', 30);
            $table->date('business_date');
            $table->decimal('debit', 20, 4)->default(0);
            $table->decimal('credit', 20, 4)->default(0);
            $table->string('source_type', 60)->nullable();
            $table->uuid('source_id')->nullable();
            $table->string('reference', 60)->nullable();
            $table->uuid('reversal_of_id')->nullable();
            $table->timestamps();

            $table->index(['budget_line_id', 'business_date']);
            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_ledger_entries');
        Schema::dropIfExists('budget_movements');
        Schema::dropIfExists('budget_allocations');
        Schema::dropIfExists('budget_lines');
        Schema::dropIfExists('budget_versions');
        Schema::dropIfExists('budgets');
    }
};
