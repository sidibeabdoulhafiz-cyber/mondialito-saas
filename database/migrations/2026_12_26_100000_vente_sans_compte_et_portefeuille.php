<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SQLite recopie une table pour en changer une colonne : ses clés étrangères ne se coupent que hors transaction.
     */
    public $withinTransaction = false;

    private const ACHATS = ['commandes_billets', 'vote_participations'];

    public function up(): void
    {
        Schema::create('affilies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->string('nom', 120);
            $table->string('email')->nullable();
            $table->string('telephone', 30)->nullable();
            $table->decimal('taux', 5, 2);
            // Dans le lien partagé au public.
            $table->string('code', 20);
            // Lien privé où l'affilié suit ses ventes, sans compte.
            $table->string('cle', 40)->unique();
            $table->boolean('est_actif')->default(true);
            $table->timestamps();
            $table->unique(['organisation_id', 'code']);
        });

        Schema::create('codes_vente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('offre_billet_id')->nullable()->constrained('offres_billets')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('type', 10);
            $table->unsignedInteger('valeur');
            $table->unsignedInteger('max_utilisations')->nullable();
            $table->date('debut')->nullable();
            $table->date('fin')->nullable();
            $table->boolean('est_actif')->default(true);
            $table->timestamps();
            $table->unique(['organisation_id', 'code']);
        });

        foreach (self::ACHATS as $nom) {
            Schema::table($nom, function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->change();
            });
            Schema::table($nom, function (Blueprint $table) {
                // Acheteur sans compte : son achat s'ouvre avec une clé secrète envoyée par e-mail.
                $table->string('client_nom', 120)->nullable();
                $table->string('client_email')->nullable()->index();
                $table->string('client_telephone', 30)->nullable();
                $table->string('cle', 40)->nullable()->unique();
            });
        }

        Schema::table('commandes_billets', function (Blueprint $table) {
            $table->unsignedInteger('reduction')->default(0);
            $table->foreignId('code_vente_id')->nullable()->constrained('codes_vente')->restrictOnDelete();
            $table->foreignId('affilie_id')->nullable()->constrained('affilies')->restrictOnDelete();
        });

        Schema::table('paiements', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
        });

        Schema::create('gains_affilies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('affilie_id')->constrained('affilies')->restrictOnDelete();
            $table->foreignId('paiement_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('vente');
            $table->unsignedInteger('montant');
            $table->string('statut', 20)->default('a_verser')->index();
            $table->boolean('est_test')->default(false);
            $table->timestamp('verse_at')->nullable();
            $table->timestamps();
        });

        Schema::create('verifications_identite', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('nom', 120);
            $table->string('piece', 20);
            // Photos rangées hors du dossier public, effacées dès la décision.
            $table->string('recto')->nullable();
            $table->string('verso')->nullable();
            $table->string('statut', 20)->default('en_attente')->index();
            $table->string('motif', 500)->nullable();
            $table->foreignId('decide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decide_at')->nullable();
            $table->timestamps();
        });

        Schema::create('retraits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('reference', 20)->unique();
            $table->unsignedInteger('montant');
            $table->string('operateur', 20);
            $table->string('numero', 30);
            $table->string('titulaire', 120);
            $table->string('statut', 20)->default('demande')->index();
            $table->string('motif', 500)->nullable();
            $table->boolean('est_test')->default(true);
            $table->foreignId('traite_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('traite_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Les achats sans compte n'ont pas d'utilisateur : la colonne reste facultative au retour en arrière.
     */
    public function down(): void
    {
        Schema::dropIfExists('retraits');
        Schema::dropIfExists('verifications_identite');
        Schema::dropIfExists('gains_affilies');
        Schema::table('commandes_billets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('code_vente_id');
            $table->dropConstrainedForeignId('affilie_id');
            $table->dropColumn('reduction');
        });

        foreach (self::ACHATS as $nom) {
            Schema::table($nom, function (Blueprint $table) {
                $table->dropUnique(['cle']);
                $table->dropIndex(['client_email']);
                $table->dropColumn(['client_nom', 'client_email', 'client_telephone', 'cle']);
            });
        }

        Schema::dropIfExists('codes_vente');
        Schema::dropIfExists('affilies');
    }
};
