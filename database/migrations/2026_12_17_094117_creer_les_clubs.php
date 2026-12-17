<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clubs (repris de Mondialito Sports) : une équipe garde son identité d'un tournoi à l'autre. Communs à toute
     * la plateforme ; les inscriptions existantes se rattachent avec « carrieres:rattacher ».
     */
    public function up(): void
    {
        Schema::create('clubs', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('slug')->unique();
            $table->string('cle')->index();
            $table->foreignId('president_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('equipes', function (Blueprint $table) {
            $table->foreignId('club_id')->nullable()->after('tournoi_id')->constrained('clubs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('equipes', fn (Blueprint $table) => $table->dropConstrainedForeignId('club_id'));
        Schema::dropIfExists('clubs');
    }
};
