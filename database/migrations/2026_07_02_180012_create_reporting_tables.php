<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->nullable()->constrained('exercises')->nullOnDelete();
            $table->string('report_code', 30);
            $table->string('format', 20)->default('html');
            $table->string('status', 30)->default('completed');
            $table->json('parameters')->nullable();
            $table->uuid('generated_by')->nullable();
            $table->timestampTz('generated_at');
            $table->timestamps();

            $table->index(['report_code', 'generated_at']);
        });

        Schema::create('report_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('exercise_id')->nullable()->constrained('exercises')->nullOnDelete();
            $table->string('report_code', 30);
            $table->string('frequency', 30)->default('monthly');
            $table->string('format', 20)->default('pdf');
            $table->timestampTz('next_run_at')->nullable();
            $table->json('parameters')->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->index(['report_code', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_schedules');
        Schema::dropIfExists('report_runs');
    }
};
