<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commitments', function (Blueprint $table) {
            $table->dropForeign(['third_party_id']);
        });

        Schema::table('commitments', function (Blueprint $table) {
            $table->uuid('third_party_id')->nullable()->change();
            $table->foreign('third_party_id')->references('id')->on('third_parties')->nullOnDelete();
        });

        Schema::table('need_validation_logs', function (Blueprint $table) {
            $table->foreignUuid('commitment_id')->nullable()->after('delegation_id')->constrained('commitments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('need_validation_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('commitment_id');
        });

        Schema::table('commitments', function (Blueprint $table) {
            $table->dropForeign(['third_party_id']);
        });

        Schema::table('commitments', function (Blueprint $table) {
            $table->uuid('third_party_id')->nullable(false)->change();
            $table->foreign('third_party_id')->references('id')->on('third_parties')->restrictOnDelete();
        });
    }
};
