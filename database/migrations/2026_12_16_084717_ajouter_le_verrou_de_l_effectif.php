<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tournoi fermé (ni « inscriptions ouvertes » ni « en cours ») : l'effectif est verrouillé pour le président.
     * Il peut demander une modification exceptionnelle, que l'organisation accorde pour une durée limitée.
     */
    public function up(): void
    {
        Schema::table('equipes', function (Blueprint $table) {
            $table->timestamp('deverrouillage_demande_at')->nullable();
            $table->string('deverrouillage_motif', 500)->nullable();
            $table->string('deverrouillage_reponse', 300)->nullable();
            $table->timestamp('deverrouille_jusqu_au')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('equipes', function (Blueprint $table) {
            $table->dropColumn(['deverrouillage_demande_at', 'deverrouillage_motif', 'deverrouillage_reponse', 'deverrouille_jusqu_au']);
        });
    }
};
