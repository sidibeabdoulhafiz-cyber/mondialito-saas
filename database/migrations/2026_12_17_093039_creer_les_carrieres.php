<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Carrières (reprises de Mondialito Sports) : un sportif garde son identité d'un tournoi et d'une organisation
     * à l'autre. Communes à toute la plateforme. Les fiches existantes se rattachent avec « carrieres:rattacher ».
     */
    public function up(): void
    {
        Schema::create('sportifs', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('prenom');
            $table->string('nom');
            $table->string('cle')->index();
            $table->date('date_naissance')->nullable();
            $table->timestamps();
        });

        Schema::table('joueurs', function (Blueprint $table) {
            $table->foreignId('sportif_id')->nullable()->after('equipe_id')->constrained('sportifs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('joueurs', fn (Blueprint $table) => $table->dropConstrainedForeignId('sportif_id'));
        Schema::dropIfExists('sportifs');
    }
};
