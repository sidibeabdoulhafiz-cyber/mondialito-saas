<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Abonnements, commissions datées, factures mensuelles, contrat organisateur signé en ligne et support.
     */
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            // Début de l'abonnement en cours (changement de forfait) ; offert jusqu'à cette date (pilotes).
            $table->timestamp('abonne_at')->nullable();
            $table->date('abonnement_offert_jusquau')->nullable();
            $table->boolean('suspendue_pour_impaye')->default(false);
        });

        Schema::create('regles_commission', function (Blueprint $table) {
            $table->id();
            $table->foreignId('forfait_id')->nullable()->constrained('forfaits')->cascadeOnDelete();
            $table->foreignId('organisation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('taux', 5, 2);
            $table->date('debut');
            $table->date('fin')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->string('numero', 20)->unique();
            // Mois facturé : son premier jour.
            $table->date('mois');
            $table->unsignedInteger('total');
            $table->string('statut', 20)->default('a_payer')->index();
            $table->date('echeance');
            $table->timestamp('relancee_at')->nullable();
            // Déclaré par l'organisateur, confirmé par la plateforme.
            $table->string('transaction_declaree', 64)->nullable();
            $table->timestamp('declaree_at')->nullable();
            $table->timestamp('payee_at')->nullable();
            $table->string('moyen', 60)->nullable();
            $table->string('motif_annulation', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('facture_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->constrained('factures')->restrictOnDelete();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            // « commission:2026-12 », « abonnement:2026-12 », « tournoi:12 » : jamais facturé deux fois.
            $table->string('cle', 60);
            $table->string('libelle');
            $table->integer('montant');
            $table->unique(['organisation_id', 'cle']);
        });

        Schema::create('contrats', function (Blueprint $table) {
            $table->id();
            $table->string('version', 20)->unique();
            $table->longText('contenu');
            $table->timestamp('publie_at')->nullable();
            $table->timestamps();
        });

        Schema::create('signatures_contrat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contrat_id')->constrained('contrats')->restrictOnDelete();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nom', 120);
            $table->string('qualite', 120);
            // Empreinte du texte signé : prouve qu'il n'a pas changé depuis.
            $table->string('empreinte', 64);
            $table->timestamp('signe_at');
            $table->unique(['contrat_id', 'organisation_id']);
        });

        Schema::create('demandes_support', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sujet', 150);
            $table->text('message');
            $table->boolean('urgente')->default(false);
            $table->text('reponse')->nullable();
            $table->timestamp('repondue_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['demandes_support', 'signatures_contrat', 'contrats', 'facture_lignes', 'factures', 'regles_commission'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('organisations', fn (Blueprint $table) => $table->dropColumn(['abonne_at', 'abonnement_offert_jusquau', 'suspendue_pour_impaye']));
    }
};
