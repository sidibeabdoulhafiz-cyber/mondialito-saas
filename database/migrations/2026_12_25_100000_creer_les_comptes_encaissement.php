<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chaque organisation encaisse sur son propre compte (cahier des charges, modèle A) : SasPay ou lien Wave. Ses
     * clés sont chiffrées.
     */
    public function up(): void
    {
        Schema::create('comptes_encaissement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->unique()->constrained()->cascadeOnDelete();
            // « saspay », « wave », ou vide : paiement en ligne fermé.
            $table->string('moyen', 20)->nullable();
            $table->text('saspay_cle')->nullable();
            $table->text('saspay_secret')->nullable();
            $table->string('wave_lien')->nullable();
            $table->timestamp('teste_at')->nullable();
            $table->timestamp('notification_at')->nullable();
            $table->timestamps();
        });

        Schema::table('paiements', function (Blueprint $table) {
            $table->string('capture', 255)->nullable();
            $table->string('capture_empreinte', 64)->nullable()->index();
            $table->string('telephone', 20)->nullable();
            $table->timestamp('recu_le')->nullable();
            $table->string('alertes', 500)->nullable();
            $table->timestamp('soumis_at')->nullable();
            $table->timestamp('verifie_at')->nullable();
            $table->foreignId('verifie_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motif_refus', 500)->nullable();
            // Argent arrivé après l'annulation de l'achat : à rembourser.
            $table->boolean('est_tardif')->default(false);

            // Un numéro de transaction saisi par un client ne doit jamais gêner une autre organisation.
            $table->dropUnique(['passerelle', 'transaction_id']);
            $table->unique(['organisation_id', 'passerelle', 'transaction_id']);
        });
    }

    public function down(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            $table->dropUnique(['organisation_id', 'passerelle', 'transaction_id']);
            $table->unique(['passerelle', 'transaction_id']);
            $table->dropIndex(['capture_empreinte']);
            $table->dropConstrainedForeignId('verifie_par');
            $table->dropColumn(['capture', 'capture_empreinte', 'telephone', 'recu_le', 'alertes', 'soumis_at', 'verifie_at', 'motif_refus', 'est_tardif']);
        });
        Schema::dropIfExists('comptes_encaissement');
    }
};
