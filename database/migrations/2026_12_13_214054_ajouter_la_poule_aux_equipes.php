<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Poule de chaque équipe, et trace du dernier tirage au sort des poules.
     */
    public function up(): void
    {
        Schema::table('equipes', function (Blueprint $table) {
            $table->foreignId('poule_id')->nullable()->after('tournoi_id')->constrained('poules')->nullOnDelete();
        });

        Schema::table('tournois', function (Blueprint $table) {
            $table->json('tirage_poules')->nullable()->after('tirage_rappel_auto');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('equipes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('poule_id');
        });

        Schema::table('tournois', function (Blueprint $table) {
            $table->dropColumn('tirage_poules');
        });
    }
};
