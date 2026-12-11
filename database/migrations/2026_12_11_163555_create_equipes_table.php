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
        Schema::create('equipes', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournoi_id')->constrained('tournois')->cascadeOnDelete();
            $table->foreignId('president_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nom', 60);
            $table->string('ville', 80)->nullable();
            $table->string('telephone', 20)->nullable();
            $table->string('statut')->default('en_attente');
            $table->string('motif_refus', 300)->nullable();
            $table->timestamp('decision_at')->nullable();
            $table->timestamps();

            $table->unique(['tournoi_id', 'nom']);
            // Un président inscrit une seule équipe par tournoi : la base le garantit aussi en cas de double envoi.
            $table->unique(['tournoi_id', 'president_id']);
            $table->index(['organisation_id', 'statut']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('equipes');
    }
};
