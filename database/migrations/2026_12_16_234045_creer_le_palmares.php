<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Palmarès (repris de Mondialito Sports) : distinctions d'une édition, proposées puis validées.
     */
    public function up(): void
    {
        Schema::create('distinctions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournoi_id')->constrained('tournois')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('libelle', 120)->nullable();
            $table->foreignId('equipe_id')->nullable()->constrained('equipes')->nullOnDelete();
            $table->foreignId('joueur_id')->nullable()->constrained('joueurs')->nullOnDelete();
            $table->string('valeur', 60)->nullable();
            $table->unsignedTinyInteger('ordre')->default(0);
            $table->string('statut', 20)->default('proposee');
            $table->foreignId('valide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('valide_at')->nullable();
            $table->timestamps();
            $table->index(['organisation_id', 'tournoi_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distinctions');
    }
};
