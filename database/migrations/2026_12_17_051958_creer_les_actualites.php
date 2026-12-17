<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Actualités de l'organisation (reprises de Mondialito Sports). Les images viendront avec le design.
     */
    public function up(): void
    {
        Schema::create('actualites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tournoi_id')->nullable()->constrained('tournois')->nullOnDelete();
            $table->string('titre');
            $table->string('slug');
            $table->string('resume', 300)->nullable();
            $table->string('categorie', 60)->nullable();
            $table->string('mots_cles')->nullable();
            $table->longText('contenu');
            $table->boolean('est_publie')->default(true);
            $table->boolean('a_la_une')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'slug']);
            $table->index(['organisation_id', 'est_publie', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actualites');
    }
};
