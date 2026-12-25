<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Paiements en ligne d'une organisation et registre financier de ses ventes. Une organisation, un compte ou un
     * achat qui a des paiements ne s'efface pas : ces lignes sont sa comptabilité.
     */
    public function up(): void
    {
        Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('reference', 20)->unique();
            $table->morphs('payable');
            $table->string('objet', 30);
            $table->unsignedInteger('montant');
            $table->string('statut', 20)->default('en_attente')->index();
            $table->string('passerelle', 30)->nullable();
            $table->boolean('est_test')->default(false);
            $table->string('session_id', 100)->nullable()->index();
            $table->string('url_paiement', 500)->nullable();
            $table->string('transaction_id', 100)->nullable();
            $table->timestamp('paye_at')->nullable();
            $table->timestamps();
            $table->unique(['passerelle', 'transaction_id']);
        });

        Schema::create('ecritures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('paiement_id')->constrained('paiements')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('libelle');
            // Une correction est une écriture inverse : ses montants sont négatifs.
            $table->integer('brut');
            $table->integer('frais');
            $table->integer('commission');
            $table->integer('net');
            $table->boolean('est_test')->default(false);
            $table->timestamp('created_at')->index();
            $table->unique(['paiement_id', 'type']);
        });

        Schema::table('forfaits', function (Blueprint $table) {
            $table->decimal('commission', 5, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('forfaits', fn (Blueprint $table) => $table->dropColumn('commission'));
        Schema::dropIfExists('ecritures');
        Schema::dropIfExists('paiements');
    }
};
