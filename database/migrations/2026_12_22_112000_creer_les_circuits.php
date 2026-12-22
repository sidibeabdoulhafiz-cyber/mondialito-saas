<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Circuits : plusieurs tournois de l'organisation, un classement général.
     */
    public function up(): void
    {
        Schema::create('circuits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 120);
            $table->string('slug', 140);
            $table->text('description')->nullable();
            $table->json('bareme');
            $table->boolean('est_publie')->default(false);
            $table->timestamps();
            $table->unique(['organisation_id', 'slug']);
        });

        Schema::create('circuit_tournoi', function (Blueprint $table) {
            $table->foreignId('circuit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournoi_id')->constrained('tournois')->cascadeOnDelete();
            $table->primary(['circuit_id', 'tournoi_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('circuit_tournoi');
        Schema::dropIfExists('circuits');
    }
};
