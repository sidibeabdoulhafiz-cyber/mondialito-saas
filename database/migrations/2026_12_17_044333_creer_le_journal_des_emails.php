<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Journal des e-mails (repris de Mondialito Sports) : à qui, quel sujet, quel modèle, et l'erreur d'un échec.
     * Le contenu des e-mails n'est pas conservé.
     */
    public function up(): void
    {
        Schema::create('emails_journal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('destinataire', 190);
            $table->string('sujet')->nullable();
            $table->string('modele', 60)->nullable();
            $table->string('statut', 20);
            $table->text('erreur')->nullable();
            $table->timestamps();
            $table->index(['organisation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emails_journal');
    }
};
