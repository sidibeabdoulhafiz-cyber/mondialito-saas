<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paramétrage complet d'un tournoi, repris de Mondialito Sports (docs/REFERENCE_PARAMETRAGE_TOURNOI.md, § 2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournois', function (Blueprint $table) {
            // Présentation
            $table->string('parrain', 120)->nullable()->after('lieu');
            $table->string('motif_report')->nullable()->after('date_fin');
            $table->date('date_debut_initiale')->nullable()->after('motif_report');
            $table->date('date_fin_initiale')->nullable()->after('date_debut_initiale');
            $table->timestamp('date_changee_at')->nullable()->after('date_fin_initiale');

            // Format sportif
            $table->json('tableau_final')->nullable()->after('systeme_croisement');
            $table->json('etapes')->nullable()->after('tableau_final');
            $table->text('regles_elimination')->nullable()->after('petite_finale');

            // Règlement de la compétition
            $table->string('regle_impair')->default('exemption_tirage')->after('regles_elimination');
            $table->string('regle_nul')->default('tirs_au_but')->after('regle_impair');
            $table->json('criteres')->nullable()->after('regle_nul');
            $table->json('bareme_fair_play')->nullable()->after('criteres');
            $table->json('regles_phases')->nullable()->after('bareme_fair_play');

            // Tirage au sort
            $table->dateTime('tirage_at')->nullable()->after('regles_phases');
            $table->string('tirage_lieu', 150)->nullable()->after('tirage_at');
            $table->string('tirage_infos', 300)->nullable()->after('tirage_lieu');
            $table->boolean('tirage_rappel_auto')->default(true)->after('tirage_infos');

            // Inscriptions
            $table->unsignedSmallInteger('licences_supplementaires_max')->nullable()->after('prix_licence');
            $table->unsignedTinyInteger('score_forfait')->default(3)->after('licences_supplementaires_max');

            // Mise en avant sur le site de l'organisation
            $table->boolean('est_epingle')->default(false)->after('score_forfait');
            $table->unsignedSmallInteger('ordre_epingle')->default(0)->after('est_epingle');
            $table->boolean('mis_en_avant')->default(false)->after('ordre_epingle');
        });

        Schema::table('tournois', function (Blueprint $table) {
            // Plafond facultatif (vide = pas de plafond), jusqu'à 500 joueurs ; 10 licences offertes par défaut.
            $table->unsignedSmallInteger('max_joueurs_equipe')->nullable()->default(null)->change();
            $table->unsignedSmallInteger('licences_gratuites')->default(10)->change();
        });
    }

    public function down(): void
    {
        Schema::table('tournois', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_joueurs_equipe')->default(20)->change();
            $table->unsignedTinyInteger('licences_gratuites')->default(0)->change();
        });

        Schema::table('tournois', function (Blueprint $table) {
            $table->dropColumn([
                'parrain', 'motif_report', 'date_debut_initiale', 'date_fin_initiale', 'date_changee_at',
                'tableau_final', 'etapes', 'regles_elimination',
                'regle_impair', 'regle_nul', 'criteres', 'bareme_fair_play', 'regles_phases',
                'tirage_at', 'tirage_lieu', 'tirage_infos', 'tirage_rappel_auto',
                'licences_supplementaires_max', 'score_forfait',
                'est_epingle', 'ordre_epingle', 'mis_en_avant',
            ]);
        });
    }
};
