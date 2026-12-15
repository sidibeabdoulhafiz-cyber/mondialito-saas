<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase finale : tours du tableau, brouillon avant publication, tirs au but, vainqueur désigné et champion.
     */
    public function up(): void
    {
        Schema::table('rencontres', function (Blueprint $table) {
            $table->unsignedTinyInteger('tour')->nullable()->after('journee');
            $table->unsignedTinyInteger('ordre')->nullable()->after('tour');
            $table->boolean('est_petite_finale')->default(false)->after('ordre');
            $table->boolean('est_publie')->default(true)->after('est_petite_finale');
            $table->unsignedTinyInteger('tab_domicile')->nullable()->after('score_exterieur');
            $table->unsignedTinyInteger('tab_exterieur')->nullable()->after('tab_domicile');
            $table->foreignId('vainqueur_designe_id')->nullable()->after('forfait_vainqueur_id')->constrained('equipes')->nullOnDelete();
        });

        Schema::table('tournois', function (Blueprint $table) {
            $table->json('qualification')->nullable()->after('ordre_tirage');
            $table->foreignId('champion_id')->nullable()->after('qualification')->constrained('equipes')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tournois', function (Blueprint $table) {
            $table->dropConstrainedForeignId('champion_id');
            $table->dropColumn('qualification');
        });

        Schema::table('rencontres', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vainqueur_designe_id');
            $table->dropColumn(['tour', 'ordre', 'est_petite_finale', 'est_publie', 'tab_domicile', 'tab_exterieur']);
        });
    }
};
