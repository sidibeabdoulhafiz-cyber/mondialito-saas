<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Annonces et sponsors de l'organisation (reprises de Mondialito Sports). Les images viendront avec le design.
     */
    public function up(): void
    {
        Schema::create('annonces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournoi_id')->nullable()->constrained('tournois')->nullOnDelete();
            $table->string('titre', 120);
            $table->string('texte', 300)->nullable();
            $table->string('lien', 500)->nullable();
            $table->string('libelle_bouton', 40)->nullable();
            $table->string('annonceur', 120)->nullable();
            $table->json('emplacements');
            $table->date('debut_at')->nullable();
            $table->date('fin_at')->nullable();
            $table->unsignedInteger('ordre')->default(0);
            $table->boolean('est_active')->default(true);
            $table->unsignedInteger('clics')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annonces');
    }
};
