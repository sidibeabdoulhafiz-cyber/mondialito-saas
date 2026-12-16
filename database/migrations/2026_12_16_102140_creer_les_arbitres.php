<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Arbitres de l'organisation (repris de Mondialito Sports) et arbitre désigné de chaque match.
     */
    public function up(): void
    {
        Schema::create('arbitres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('prenom', 100);
            $table->string('nom', 50);
            $table->string('telephone', 30)->nullable();
            $table->boolean('est_actif')->default(true);
            $table->timestamps();
            $table->index(['organisation_id', 'est_actif']);
        });

        Schema::table('rencontres', function (Blueprint $table) {
            $table->foreignId('arbitre_id')->nullable()->constrained('arbitres')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rencontres', function (Blueprint $table) {
            $table->dropConstrainedForeignId('arbitre_id');
        });

        Schema::dropIfExists('arbitres');
    }
};
