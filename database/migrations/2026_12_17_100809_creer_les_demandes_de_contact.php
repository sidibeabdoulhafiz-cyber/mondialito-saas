<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Demandes reçues par le formulaire de contact de l'organisation (reprises de Mondialito Sports).
     */
    public function up(): void
    {
        Schema::create('demandes_contact', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 20)->unique();
            $table->string('nom', 120);
            $table->string('email');
            $table->string('telephone', 30)->nullable();
            $table->string('sujet', 160);
            $table->text('message');
            $table->string('statut', 20)->default('nouvelle');
            $table->timestamp('traitee_at')->nullable();
            $table->timestamps();
            $table->index(['organisation_id', 'statut']);
        });

        Schema::create('historique_contact', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('demande_contact_id')->constrained('demandes_contact')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->text('contenu')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historique_contact');
        Schema::dropIfExists('demandes_contact');
    }
};
