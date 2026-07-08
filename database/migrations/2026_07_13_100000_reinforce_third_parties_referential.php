<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 1 « Tiers » — Fondations du référentiel centralisé (colonnes additives + tables dédiées).
 *
 * Enrichit la table existante `third_parties` (aucun référentiel parallèle) avec l'identification
 * complète, les coordonnées, le représentant légal, le versionnage et les acteurs de qualification ;
 * ajoute les tables dédiées catégories (+ liens N-N), contacts, adresses et profil fiscal. Toutes les
 * colonnes sont nullables / à défaut sûr — aucune donnée existante n'est perdue. Réversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('third_parties', function (Blueprint $table) {
            $table->boolean('is_person')->default(false)->after('type'); // personne physique vs morale
            // Identification.
            $table->string('legal_status', 60)->nullable()->after('legal_name');   // statut juridique
            $table->string('commercial_name')->nullable()->after('legal_status');    // nom commercial
            $table->string('first_name')->nullable()->after('commercial_name');
            $table->string('last_name')->nullable()->after('first_name');
            $table->string('acronym', 40)->nullable()->after('last_name');           // sigle
            $table->string('nationality', 60)->nullable()->after('acronym');
            $table->string('registration_country', 3)->nullable()->after('nationality');
            $table->date('birth_or_creation_date')->nullable()->after('registration_country');
            $table->string('activity_sector')->nullable()->after('birth_or_creation_date');
            $table->string('legal_form', 60)->nullable()->after('activity_sector');
            $table->string('statistical_no', 60)->nullable()->after('legal_form');
            $table->string('social_security_no', 60)->nullable()->after('statistical_no');
            $table->string('internal_supplier_no', 60)->nullable()->after('social_security_no');
            // Coordonnées.
            $table->string('address')->nullable()->after('internal_supplier_no');
            $table->string('city', 120)->nullable()->after('address');
            $table->string('region', 120)->nullable()->after('city');
            $table->string('po_box', 60)->nullable()->after('region');
            $table->string('phone', 60)->nullable()->after('po_box');
            $table->string('phone_secondary', 60)->nullable()->after('phone');
            $table->string('email')->nullable()->after('phone_secondary');
            $table->string('website')->nullable()->after('email');
            // Représentant légal.
            $table->string('rep_name')->nullable()->after('website');
            $table->string('rep_function', 120)->nullable()->after('rep_name');
            $table->string('rep_phone', 60)->nullable()->after('rep_function');
            $table->string('rep_email')->nullable()->after('rep_phone');
            $table->string('rep_id_document', 120)->nullable()->after('rep_email');
            $table->date('rep_mandate_valid_until')->nullable()->after('rep_id_document');
            // Versionnage & qualification.
            $table->uuid('parent_id')->nullable()->after('rep_mandate_valid_until'); // fiche principale (fusion/version)
            $table->unsignedInteger('version')->default(1)->after('parent_id');
            $table->uuid('created_by')->nullable()->after('version');
            $table->uuid('validated_by')->nullable()->after('created_by');
            $table->timestamp('validated_at')->nullable()->after('validated_by');
            $table->text('notes')->nullable()->after('validated_at');

            $table->index('parent_id');
            $table->index('tax_id');
            $table->foreign('parent_id')->references('id')->on('third_parties')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('validated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('third_party_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40)->unique();
            $table->string('label');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('third_party_category_links', function (Blueprint $table) {
            $table->uuid('third_party_id');
            $table->uuid('third_party_category_id');
            $table->timestamps();

            $table->primary(['third_party_id', 'third_party_category_id']);
            $table->foreign('third_party_id')->references('id')->on('third_parties')->cascadeOnDelete();
            $table->foreign('third_party_category_id')->references('id')->on('third_party_categories')->cascadeOnDelete();
        });

        Schema::create('third_party_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('third_party_id');
            $table->string('name');
            $table->string('function', 120)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('email')->nullable();
            $table->string('contact_type', 40)->nullable(); // commercial | technique | comptable | juridique …
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index('third_party_id');
            $table->foreign('third_party_id')->references('id')->on('third_parties')->cascadeOnDelete();
        });

        Schema::create('third_party_addresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('third_party_id');
            $table->string('address_type', 30)->default('main'); // main | billing | delivery
            $table->string('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('country_code', 3)->nullable();
            $table->string('po_box', 60)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index('third_party_id');
            $table->foreign('third_party_id')->references('id')->on('third_parties')->cascadeOnDelete();
        });

        Schema::create('third_party_tax_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('third_party_id')->unique();
            $table->string('tax_regime', 60)->nullable();
            $table->boolean('is_taxable')->default(true);
            $table->json('withholding_codes')->nullable();       // catégories de retenues applicables
            $table->string('exemptions')->nullable();
            $table->date('exemption_from')->nullable();
            $table->date('exemption_until')->nullable();
            $table->string('fiscal_cert_no', 80)->nullable();
            $table->date('fiscal_cert_valid_until')->nullable();
            $table->string('social_status', 60)->nullable();
            $table->date('social_cert_valid_until')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('third_party_id')->references('id')->on('third_parties')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_tax_profiles');
        Schema::dropIfExists('third_party_addresses');
        Schema::dropIfExists('third_party_contacts');
        Schema::dropIfExists('third_party_category_links');
        Schema::dropIfExists('third_party_categories');

        Schema::table('third_parties', function (Blueprint $table) {
            $table->dropForeign(['parent_id']);
            $table->dropForeign(['created_by']);
            $table->dropForeign(['validated_by']);
            $table->dropIndex(['parent_id']);
            $table->dropIndex(['tax_id']);
            $table->dropColumn([
                'is_person', 'legal_status', 'commercial_name', 'first_name', 'last_name', 'acronym',
                'nationality', 'registration_country', 'birth_or_creation_date', 'activity_sector',
                'legal_form', 'statistical_no', 'social_security_no', 'internal_supplier_no',
                'address', 'city', 'region', 'po_box', 'phone', 'phone_secondary', 'email', 'website',
                'rep_name', 'rep_function', 'rep_phone', 'rep_email', 'rep_id_document', 'rep_mandate_valid_until',
                'parent_id', 'version', 'created_by', 'validated_by', 'validated_at', 'notes',
            ]);
        });
    }
};
