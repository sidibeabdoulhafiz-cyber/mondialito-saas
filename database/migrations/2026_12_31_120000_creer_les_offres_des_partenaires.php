<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Partenaires de la plateforme : leurs offres aux organisateurs, et les organisations qui en profitent. Un code promo peut
 * aussi être annoncé à tous les organisateurs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offres_partenaires', function (Blueprint $table): void {
            $table->id();
            $table->string('partenaire', 120);
            $table->string('logo')->nullable();
            $table->string('titre', 120);
            $table->text('description')->nullable();
            $table->text('conditions')->nullable();
            $table->string('code', 60)->nullable();
            $table->string('lien', 500)->nullable();
            $table->json('forfaits')->nullable();
            $table->date('debut')->nullable();
            $table->date('fin')->nullable();
            $table->boolean('est_active')->default(true);
            $table->boolean('sur_le_site')->default(false);
            $table->unsignedInteger('ordre')->default(0);
            $table->timestamps();
        });

        Schema::create('offre_partenaire_organisation', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offre_partenaire_id')->constrained('offres_partenaires')->cascadeOnDelete();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['offre_partenaire_id', 'organisation_id'], 'offre_partenaire_unique');
        });

        Schema::table('codes_promo', function (Blueprint $table): void {
            $table->string('titre', 120)->nullable();
            $table->boolean('est_public')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('codes_promo', fn (Blueprint $table) => $table->dropColumn(['titre', 'est_public']));
        Schema::dropIfExists('offre_partenaire_organisation');
        Schema::dropIfExists('offres_partenaires');
    }
};
