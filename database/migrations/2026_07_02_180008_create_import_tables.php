<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->nullable()->constrained('exercises')->nullOnDelete();
            $table->string('import_type', 60);
            $table->string('model_version', 30)->nullable();
            $table->uuid('source_document_id')->nullable();
            $table->string('file_hash', 64)->nullable();
            $table->string('original_filename', 255)->nullable();
            $table->string('status', 30)->default('pending');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('accepted_rows')->default(0);
            $table->unsignedInteger('rejected_rows')->default(0);
            $table->uuid('started_by')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->text('report_summary')->nullable();
            $table->timestamps();

            $table->index(['import_type', 'status']);
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('import_job_id')->constrained('import_jobs')->cascadeOnDelete();
            $table->unsignedInteger('row_no');
            $table->json('raw_data')->nullable();
            $table->json('normalized_data')->nullable();
            $table->string('status', 30)->default('pending');
            $table->string('target_type', 60)->nullable();
            $table->uuid('target_id')->nullable();
            $table->timestamps();

            $table->index(['import_job_id', 'status']);
        });

        Schema::create('import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_row_id')->constrained('import_rows')->cascadeOnDelete();
            $table->string('field_name', 60)->nullable();
            $table->string('error_code', 30);
            $table->string('severity', 20)->default('error');
            $table->text('message');
            $table->string('suggested_value', 255)->nullable();
            $table->timestamps();

            $table->index(['error_code', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_errors');
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('import_jobs');
    }
};
