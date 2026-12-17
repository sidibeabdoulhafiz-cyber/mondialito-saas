<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Forfaits (cahier des charges) : prix, limites et fonctions se règlent dans la console plateforme.
     * Les trois forfaits du lancement sont créés une fois ici, comme point de départ modifiable.
     */
    public function up(): void
    {
        Schema::create('forfaits', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('nom', 60);
            $table->unsignedInteger('prix')->default(0);
            $table->string('periode', 20)->nullable();
            $table->unsignedSmallInteger('max_tournois_actifs')->nullable();
            $table->unsignedSmallInteger('max_staff')->nullable();
            $table->boolean('mention_plateforme')->default(true);
            $table->json('fonctions');
            $table->boolean('par_defaut')->default(false);
            $table->unsignedTinyInteger('ordre')->default(0);
            $table->timestamps();
        });

        Schema::table('organisations', function (Blueprint $table) {
            $table->foreignId('forfait_id')->nullable()->constrained('forfaits')->nullOnDelete();
        });

        $gratuit = ['page-publique', 'creation-tournoi', 'inscription-equipes', 'effectifs', 'tirage-et-poules', 'programmation',
            'feuille-de-match', 'classements', 'phase-finale', 'licences', 'votes-gratuits', 'notifications', 'partage-whatsapp', 'palmares'];
        $pro = [...$gratuit, 'paiement-en-ligne', 'billetterie', 'votes-payants', 'recettes'];
        $maintenant = now();

        DB::table('forfaits')->insert([
            ['slug' => 'gratuit', 'nom' => 'Gratuit', 'prix' => 0, 'periode' => null, 'max_tournois_actifs' => 1, 'max_staff' => 2,
                'mention_plateforme' => true, 'fonctions' => json_encode($gratuit), 'par_defaut' => true, 'ordre' => 1, 'created_at' => $maintenant, 'updated_at' => $maintenant],
            ['slug' => 'pro', 'nom' => 'Pro', 'prix' => 25000, 'periode' => 'tournoi', 'max_tournois_actifs' => null, 'max_staff' => 5,
                'mention_plateforme' => true, 'fonctions' => json_encode($pro), 'par_defaut' => false, 'ordre' => 2, 'created_at' => $maintenant, 'updated_at' => $maintenant],
            ['slug' => 'pro-max', 'nom' => 'Pro Max', 'prix' => 75000, 'periode' => 'an', 'max_tournois_actifs' => null, 'max_staff' => null,
                'mention_plateforme' => false, 'fonctions' => json_encode([...$pro, 'marque-blanche', 'grands-organisateurs']), 'par_defaut' => false, 'ordre' => 3, 'created_at' => $maintenant, 'updated_at' => $maintenant],
        ]);
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('forfait_id');
        });

        Schema::dropIfExists('forfaits');
    }
};
