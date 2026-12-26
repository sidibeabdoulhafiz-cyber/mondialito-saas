<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Carrousel de l'accueil et des tournois, thème graphique d'une édition (repris de Mondialito Sports), couleur et
     * partenaires propres à chaque tournoi.
     */
    public function up(): void
    {
        Schema::create('diapos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            // Sans tournoi : diapositive de la page d'accueil.
            $table->foreignId('tournoi_id')->nullable()->constrained('tournois')->cascadeOnDelete();
            $table->foreignId('rencontre_id')->nullable()->constrained('rencontres')->cascadeOnDelete();
            $table->string('titre', 120)->nullable();
            $table->string('sous_titre', 160)->nullable();
            $table->string('image')->nullable();
            $table->string('lien', 500)->nullable();
            $table->unsignedInteger('ordre')->default(0);
            $table->boolean('est_active')->default(true);
            $table->timestamps();
        });

        Schema::create('themes_tournoi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 80);
            $table->string('cadre_logo')->nullable();
            $table->unsignedTinyInteger('cadre_marge')->default(18);
            $table->string('symbole_vs')->nullable();
            $table->string('element_tournant')->nullable();
            $table->string('decor_gauche')->nullable();
            $table->string('decor_droite')->nullable();
            $table->timestamps();
        });

        Schema::table('tournois', function (Blueprint $table) {
            // Tirée du logo du tournoi, ou choisie ; vide : celle de l'organisation.
            $table->string('couleur', 7)->nullable()->after('logo');
            $table->foreignId('theme_tournoi_id')->nullable()->constrained('themes_tournoi')->nullOnDelete();
        });

        Schema::table('partenaires', function (Blueprint $table) {
            // Vide : partenaire de toute l'organisation.
            $table->foreignId('tournoi_id')->nullable()->after('organisation_id')->constrained('tournois')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('partenaires', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tournoi_id');
        });

        Schema::table('tournois', function (Blueprint $table) {
            $table->dropConstrainedForeignId('theme_tournoi_id');
            $table->dropColumn('couleur');
        });

        Schema::dropIfExists('themes_tournoi');
        Schema::dropIfExists('diapos');
    }
};
