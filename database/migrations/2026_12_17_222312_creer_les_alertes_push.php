<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Alertes Web Push (reprises de Mondialito Sports). Chaque site d'organisation a son propre service worker :
     * un abonnement appartient donc à une organisation.
     */
    public function up(): void
    {
        Schema::create('abonnements_push', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('endpoint');
            $table->string('endpoint_hash', 64);
            $table->string('cle_p256dh');
            $table->string('cle_auth');
            $table->string('encodage', 20)->default('aes128gcm');
            $table->json('themes');
            $table->string('navigateur', 80)->nullable();
            $table->unsignedSmallInteger('echecs')->default(0);
            $table->timestamp('dernier_envoi_at')->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'endpoint_hash']);
        });

        Schema::create('suivis_tournois', function (Blueprint $table) {
            $table->id();
            $table->foreignId('abonnement_push_id')->constrained('abonnements_push')->cascadeOnDelete();
            $table->foreignId('tournoi_id')->constrained('tournois')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['abonnement_push_id', 'tournoi_id']);
        });

        Schema::create('notifications_push', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('titre', 120);
            $table->string('corps', 300);
            $table->string('url', 500)->nullable();
            $table->string('cible', 20)->default('tous');
            $table->string('theme', 30)->nullable();
            $table->foreignId('cible_tournoi_id')->nullable()->constrained('tournois')->nullOnDelete();
            $table->string('declencheur', 30)->default('manuel');
            $table->nullableMorphs('source');
            $table->foreignId('envoye_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('statut', 20)->default('en_attente');
            $table->unsignedInteger('nb_cibles')->default(0);
            $table->unsignedInteger('nb_succes')->default(0);
            $table->unsignedInteger('nb_echecs')->default(0);
            $table->unsignedInteger('nb_expires')->default(0);
            $table->timestamp('envoyee_at')->nullable();
            $table->timestamps();
            $table->index(['declencheur', 'source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications_push');
        Schema::dropIfExists('suivis_tournois');
        Schema::dropIfExists('abonnements_push');
    }
};
