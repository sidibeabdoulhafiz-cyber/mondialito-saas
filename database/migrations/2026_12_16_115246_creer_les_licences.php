<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Licences des joueurs (reprises de Mondialito Sports) : une par joueur et par tournoi, avec un numéro public.
     */
    public function up(): void
    {
        Schema::create('licences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('joueur_id')->constrained('joueurs')->cascadeOnDelete();
            $table->foreignId('equipe_id')->constrained('equipes')->cascadeOnDelete();
            $table->foreignId('tournoi_id')->constrained('tournois')->cascadeOnDelete();
            $table->boolean('est_gratuit')->default(true);
            $table->string('statut', 20)->default('active');
            $table->string('numero_licence')->unique();
            $table->date('expire_at')->nullable();
            $table->timestamps();
            $table->unique(['tournoi_id', 'joueur_id']);
            $table->index(['organisation_id', 'tournoi_id', 'equipe_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('licences');
    }
};
