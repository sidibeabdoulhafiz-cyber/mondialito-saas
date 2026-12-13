<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('joueurs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipe_id')->constrained()->cascadeOnDelete();
            $table->string('prenom', 80);
            $table->string('nom', 80);
            $table->string('poste')->nullable();
            $table->unsignedTinyInteger('numero')->nullable();
            $table->date('date_naissance')->nullable();
            $table->string('photo')->nullable();
            $table->boolean('est_actif')->default(true);
            $table->timestamp('retrait_demande_at')->nullable();
            $table->string('retrait_motif', 300)->nullable();
            $table->string('retrait_reponse', 300)->nullable();
            $table->timestamps();

            $table->index(['equipe_id', 'est_actif']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('joueurs');
    }
};
