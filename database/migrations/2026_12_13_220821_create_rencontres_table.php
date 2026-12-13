<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Matchs d'un tournoi (« rencontres » : « match » est un mot réservé de PHP).
     */
    public function up(): void
    {
        Schema::create('rencontres', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournoi_id')->constrained('tournois')->cascadeOnDelete();
            $table->foreignId('poule_id')->nullable()->constrained('poules')->cascadeOnDelete();
            $table->string('phase', 30)->default('groupes');
            $table->string('numero', 10);
            $table->unsignedTinyInteger('journee')->nullable();
            $table->foreignId('equipe_domicile_id')->constrained('equipes')->cascadeOnDelete();
            $table->foreignId('equipe_exterieur_id')->constrained('equipes')->cascadeOnDelete();
            $table->string('statut')->default('planifie');
            $table->dateTime('date_heure')->nullable();
            $table->string('terrain', 120)->nullable();
            $table->unsignedTinyInteger('score_domicile')->nullable();
            $table->unsignedTinyInteger('score_exterieur')->nullable();
            $table->string('forfait', 10)->nullable();
            $table->foreignId('forfait_vainqueur_id')->nullable()->constrained('equipes')->nullOnDelete();
            $table->string('motif_report', 200)->nullable();
            $table->timestamps();

            $table->unique(['tournoi_id', 'numero']);
            $table->index(['tournoi_id', 'statut']);
        });

        Schema::table('tournois', function (Blueprint $table) {
            $table->json('ordre_tirage')->nullable()->after('tirage_poules');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tournois', function (Blueprint $table) {
            $table->dropColumn('ordre_tirage');
        });

        Schema::dropIfExists('rencontres');
    }
};
