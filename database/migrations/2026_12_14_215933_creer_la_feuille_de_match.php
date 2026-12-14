<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Feuille de match : buts, cartons et journal. Rien n'est effacé : une erreur est annulée avec un motif.
     */
    public function up(): void
    {
        foreach (['buts', 'cartons'] as $nom) {
            Schema::create($nom, function (Blueprint $table) use ($nom) {
                $table->id();
                $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
                $table->foreignId('rencontre_id')->constrained('rencontres')->cascadeOnDelete();
                $table->foreignId('equipe_id')->constrained('equipes')->cascadeOnDelete();
                $table->foreignId('joueur_id')->constrained('joueurs');
                $table->string('type', 20);
                $table->unsignedTinyInteger('minute')->nullable();

                if ($nom === 'cartons') {
                    $table->string('raison', 200)->nullable();
                }

                $table->uuid()->unique();
                $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('annule_at')->nullable();
                $table->foreignId('annule_par_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('motif_annulation', 250)->nullable();
                $table->timestamps();

                $table->index(['rencontre_id', 'annule_at']);
            });
        }

        Schema::create('evenements_rencontre', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rencontre_id')->constrained('rencontres')->cascadeOnDelete();
            $table->string('type', 20);
            $table->foreignId('equipe_id')->nullable()->constrained('equipes')->nullOnDelete();
            $table->foreignId('joueur_id')->nullable()->constrained('joueurs')->nullOnDelete();
            $table->unsignedTinyInteger('minute')->nullable();
            $table->string('details', 500)->nullable();
            $table->string('motif', 250)->nullable();
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('rencontres', function (Blueprint $table) {
            $table->timestamp('feuille_validee_at')->nullable();
            $table->foreignId('feuille_validee_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rapport')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rencontres', function (Blueprint $table) {
            $table->dropConstrainedForeignId('feuille_validee_par_id');
            $table->dropColumn(['feuille_validee_at', 'rapport']);
        });

        Schema::dropIfExists('evenements_rencontre');
        Schema::dropIfExists('cartons');
        Schema::dropIfExists('buts');
    }
};
