<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Éditions passées (reprises de Mondialito Sports) : tournois joués avant la plateforme, saisis après coup, et
     * « joueur inconnu » d'une équipe, qui porte les buts dont le buteur n'est pas connu.
     */
    public function up(): void
    {
        Schema::table('tournois', function (Blueprint $table) {
            $table->boolean('est_archive')->default(false)->after('statut');
        });

        Schema::table('joueurs', function (Blueprint $table) {
            $table->boolean('inconnu')->default(false)->after('est_actif');
        });
    }

    public function down(): void
    {
        Schema::table('joueurs', fn (Blueprint $table) => $table->dropColumn('inconnu'));
        Schema::table('tournois', fn (Blueprint $table) => $table->dropColumn('est_archive'));
    }
};
