<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Offres de billets d'un tournoi ou d'un match, commandes, et un billet à QR code par personne.
     */
    public function up(): void
    {
        Schema::create('offres_billets', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('tournoi_id')->constrained('tournois')->cascadeOnDelete();
            $table->foreignId('rencontre_id')->nullable()->constrained('rencontres')->nullOnDelete();
            $table->string('libelle', 120);
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('prix')->default(0);
            $table->unsignedInteger('quota')->nullable();
            $table->unsignedSmallInteger('max_par_commande')->default(10);
            $table->timestamp('vente_fin_at')->nullable();
            $table->boolean('est_active')->default(true);
            $table->boolean('visible_autres_tournois')->default(false);
            $table->timestamps();
        });

        Schema::create('commandes_billets', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('offre_billet_id')->constrained('offres_billets')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantite');
            $table->unsignedInteger('montant');
            $table->json('titulaires');
            $table->string('statut', 20)->default('en_attente')->index();
            $table->timestamps();
        });

        Schema::create('billets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('commande_billet_id')->constrained('commandes_billets')->restrictOnDelete();
            $table->foreignId('offre_billet_id')->constrained('offres_billets')->restrictOnDelete();
            $table->string('numero', 20)->unique();
            $table->string('code', 40)->unique();
            $table->string('titulaire', 120);
            $table->string('statut', 20)->default('valide')->index();
            $table->timestamp('utilise_at')->nullable();
            $table->foreignId('controle_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billets');
        Schema::dropIfExists('commandes_billets');
        Schema::dropIfExists('offres_billets');
    }
};
