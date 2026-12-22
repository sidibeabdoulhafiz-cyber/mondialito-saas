<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Demande d'accès organisateur, niveaux basique et vérifié, assistant de démarrage.
     */
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('ville', 80)->nullable();
            $table->text('presentation')->nullable();
            $table->timestamp('acces_refuse_at')->nullable();
            $table->string('acces_reponse', 500)->nullable();
            $table->string('niveau', 20)->default('basique');
            $table->timestamp('verification_demandee_at')->nullable();
            $table->text('verification_message')->nullable();
            $table->string('verification_reponse', 500)->nullable();
            $table->timestamp('verifie_at')->nullable();
            $table->timestamp('demarrage_masque_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organisations', fn (Blueprint $table) => $table->dropColumn([
            'ville', 'presentation', 'acces_refuse_at', 'acces_reponse', 'niveau', 'verification_demandee_at',
            'verification_message', 'verification_reponse', 'verifie_at', 'demarrage_masque_at',
        ]));
    }
};
