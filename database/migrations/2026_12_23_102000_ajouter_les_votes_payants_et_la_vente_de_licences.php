<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Votes payants (prix d'une voix) et achat de licences supplémentaires par les présidents d'équipe.
     */
    public function up(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->unsignedInteger('prix_voix')->default(0);
            $table->unsignedSmallInteger('max_voix_par_achat')->default(50);
        });

        Schema::create('commandes_licences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('tournoi_id')->nullable()->constrained('tournois')->nullOnDelete();
            $table->foreignId('equipe_id')->nullable()->constrained('equipes')->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Vide : licences achetées d'avance, à attribuer plus tard.
            $table->json('joueurs');
            $table->unsignedSmallInteger('quantite');
            $table->unsignedInteger('montant');
            $table->string('statut', 20)->default('en_attente');
            $table->timestamps();
            $table->index(['equipe_id', 'tournoi_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commandes_licences');
        Schema::table('votes', fn (Blueprint $table) => $table->dropColumn(['prix_voix', 'max_voix_par_achat']));
    }
};
