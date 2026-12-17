<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Votes du public (repris de Mondialito Sports) : gratuits, une voix par compte. Les votes payants
     * viendront avec le paiement en ligne.
     */
    public function up(): void
    {
        Schema::create('votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournoi_id')->nullable()->constrained('tournois')->nullOnDelete();
            $table->string('titre');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->timestamp('debut_at')->nullable();
            $table->timestamp('fin_at')->nullable();
            $table->boolean('est_publie')->default(false);
            $table->boolean('resultats_publics')->default(true);
            $table->timestamps();
            $table->unique(['organisation_id', 'slug']);
        });

        Schema::create('vote_candidats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vote_id')->constrained('votes')->cascadeOnDelete();
            $table->string('nom');
            $table->string('precision')->nullable();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        Schema::create('vote_participations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vote_id')->constrained('votes')->cascadeOnDelete();
            $table->foreignId('vote_candidat_id')->constrained('vote_candidats')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('voix')->default(1);
            $table->string('statut', 20)->default('comptee');
            // « vote:compte » : une seule voix gratuite par compte, garantie par la base.
            $table->string('cle_gratuite', 40)->nullable()->unique();
            $table->timestamps();
            $table->index(['vote_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vote_participations');
        Schema::dropIfExists('vote_candidats');
        Schema::dropIfExists('votes');
    }
};
