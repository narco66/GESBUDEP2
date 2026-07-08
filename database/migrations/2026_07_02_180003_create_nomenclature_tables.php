<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('code', 3)->unique();
            $table->string('label', 60);
            $table->unsignedTinyInteger('minor_units')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('base_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignUuid('quote_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->date('rate_date');
            $table->decimal('rate', 20, 10);
            $table->string('source', 60)->nullable();
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->unique(['base_currency_id', 'quote_currency_id', 'rate_date', 'source']);
        });

        Schema::create('nomenclature_dimensions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->string('label', 120);
            $table->boolean('hierarchy_enabled')->default(true);
            $table->boolean('exercise_specific')->default(true);
            $table->timestamps();
        });

        Schema::create('nomenclature_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->foreignUuid('dimension_id')->constrained('nomenclature_dimensions')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('status', 30)->default('draft');
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['exercise_id', 'dimension_id', 'version_no']);
        });

        Schema::create('nomenclature_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('version_id')->constrained('nomenclature_versions')->restrictOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->string('code', 30);
            $table->string('label', 255);
            $table->unsignedSmallInteger('level_no')->default(0);
            $table->string('account_code', 30)->nullable();
            $table->string('status', 30)->default('active');
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->timestamps();

            $table->unique(['version_id', 'code']);
            $table->index(['parent_id', 'level_no']);
        });

        Schema::table('nomenclature_items', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('nomenclature_items')->restrictOnDelete();
        });

        Schema::create('funding_sources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->nullable()->constrained('exercises')->nullOnDelete();
            $table->string('code', 30);
            $table->string('label', 255);
            $table->string('type', 30)->default('internal');
            $table->foreignUuid('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->decimal('planned_amount', 20, 4)->default(0);
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->unique(['exercise_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('funding_sources');
        Schema::dropIfExists('nomenclature_items');
        Schema::dropIfExists('nomenclature_versions');
        Schema::dropIfExists('nomenclature_dimensions');
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('currencies');
    }
};
