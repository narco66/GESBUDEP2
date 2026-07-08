<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pap_items', function (Blueprint $table) {
            $table->decimal('actual_cost', 18, 4)->nullable()->after('planned_cost');
        });

        Schema::create('indicator_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('indicator_id')->constrained('indicators')->restrictOnDelete();
            $table->foreignUuid('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->decimal('actual_value', 18, 4);
            $table->date('recorded_at');
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['indicator_id', 'exercise_id']);
        });

        Schema::create('integration_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider', 60);
            $table->string('direction', 20);
            $table->string('event_type', 80);
            $table->string('status', 30)->default('pending');
            $table->string('reference', 120)->nullable();
            $table->jsonb('payload')->nullable();
            $table->jsonb('response')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'status']);
            $table->index('reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('indicator_values');
        Schema::table('pap_items', function (Blueprint $table) {
            $table->dropColumn('actual_cost');
        });
    }
};
