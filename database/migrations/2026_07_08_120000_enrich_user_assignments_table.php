<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_assignments', function (Blueprint $table) {
            $table->string('reason', 500)->nullable()->after('status');
            $table->text('observations')->nullable()->after('reason');
            $table->foreignUuid('supervisor_id')->nullable()->after('observations')->constrained('users')->nullOnDelete();
            $table->foreignUuid('validated_by')->nullable()->after('supervisor_id')->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->after('validated_by')->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();

            $table->index(['organization_unit_id', 'status']);
            $table->index(['status', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::table('user_assignments', function (Blueprint $table) {
            $table->dropForeign(['supervisor_id']);
            $table->dropForeign(['validated_by']);
            $table->dropForeign(['created_by']);
            $table->dropForeign(['updated_by']);
            $table->dropColumn(['reason', 'observations', 'supervisor_id', 'validated_by', 'created_by', 'updated_by']);
            $table->dropIndex(['organization_unit_id', 'status']);
            $table->dropIndex(['status', 'end_date']);
        });
    }
};
