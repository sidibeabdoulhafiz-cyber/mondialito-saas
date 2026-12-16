<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fiches de match à cocher (reprise de Mondialito Sports) : chaque impression garde la position de ses cases,
     * pour relire ensuite la photo de la fiche remplie.
     */
    public function up(): void
    {
        Schema::create('fiches_cochees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rencontre_id')->constrained('rencontres')->cascadeOnDelete();
            $table->string('code', 16)->unique();
            $table->json('layout');
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->json('resultat')->nullable();
            $table->string('photo')->nullable();
            $table->timestamp('verifiee_at')->nullable();
            $table->foreignId('verifiee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['rencontre_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiches_cochees');
    }
};
