<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contact (repris de Mondialito Sports) : pièce jointe d'une réponse, gardée hors du dossier public, et personne
     * du staff qui suit la demande.
     */
    public function up(): void
    {
        Schema::table('historique_contact', function (Blueprint $table) {
            $table->string('piece_jointe')->nullable()->after('contenu');
            $table->string('piece_jointe_nom', 120)->nullable()->after('piece_jointe');
        });

        Schema::table('demandes_contact', function (Blueprint $table) {
            $table->foreignId('assigne_a')->nullable()->after('statut')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('demandes_contact', fn (Blueprint $table) => $table->dropConstrainedForeignId('assigne_a'));
        Schema::table('historique_contact', fn (Blueprint $table) => $table->dropColumn(['piece_jointe', 'piece_jointe_nom']));
    }
};
