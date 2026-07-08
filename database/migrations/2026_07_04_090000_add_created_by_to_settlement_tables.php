<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Traçabilité du créateur (maker) pour la séparation des fonctions par document :
 * permet de vérifier « créateur ≠ validateur » au moment de la validation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('liquidations', function (Blueprint $table) {
            $table->uuid('created_by')->nullable()->after('status');
        });

        Schema::table('payment_orders', function (Blueprint $table) {
            $table->uuid('created_by')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('liquidations', function (Blueprint $table) {
            $table->dropColumn('created_by');
        });

        Schema::table('payment_orders', function (Blueprint $table) {
            $table->dropColumn('created_by');
        });
    }
};
