<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tournois', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('nom');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->string('lieu')->nullable();
            $table->date('date_debut')->nullable();
            $table->date('date_fin')->nullable();
            $table->string('statut')->default('brouillon')->index();
            $table->unsignedSmallInteger('numero_edition')->nullable();

            // Format, figé à l'ouverture des inscriptions
            $table->string('format')->default('poules');
            $table->unsignedSmallInteger('max_equipes')->default(16);
            $table->unsignedTinyInteger('equipes_par_poule')->nullable();
            $table->unsignedTinyInteger('qualifies_par_poule')->nullable();
            $table->string('choix_repechage')->nullable();
            $table->string('systeme_croisement')->nullable();
            $table->boolean('petite_finale')->default(false);

            // Inscriptions et effectifs (montants en F CFA)
            $table->unsignedInteger('montant_inscription')->default(0);
            $table->unsignedTinyInteger('max_joueurs_equipe')->default(20);
            $table->unsignedTinyInteger('licences_gratuites')->default(0);
            $table->unsignedInteger('prix_licence')->default(0);

            $table->timestamp('ouvert_at')->nullable();
            $table->timestamps();

            $table->unique(['organisation_id', 'slug']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tournois');
    }
};
