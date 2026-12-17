<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Entraîneurs (repris de Mondialito Sports) : suivis d'une équipe et d'un tournoi à l'autre, communs à toute la
     * plateforme. Seul leur nom est public.
     */
    public function up(): void
    {
        Schema::create('entraineurs', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 120);
            $table->string('slug')->unique();
            $table->string('cle')->index();
            $table->foreignId('ajoute_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('equipes', function (Blueprint $table) {
            $table->foreignId('entraineur_id')->nullable()->after('entraineur')->constrained('entraineurs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('equipes', fn (Blueprint $table) => $table->dropConstrainedForeignId('entraineur_id'));
        Schema::dropIfExists('entraineurs');
    }
};
