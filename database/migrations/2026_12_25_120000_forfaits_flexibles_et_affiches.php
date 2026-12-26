<?php

use App\Enums\Fonction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Forfaits réglables (mention, affiches, conceptions), studio d'affiches, codes promo et avantages.
     */
    public function up(): void
    {
        Schema::table('forfaits', function (Blueprint $table) {
            $table->string('description', 255)->nullable();
            // Avantages affichés à l'organisateur, en texte libre.
            $table->json('avantages')->nullable();
            $table->boolean('mis_en_avant')->default(false);
            $table->boolean('est_visible')->default(true);
            // Studio automatique : types ouverts, nombre par mois (vide = illimité), partenaires par affiche, fichier A4.
            $table->json('affiches_types')->nullable();
            $table->unsignedSmallInteger('affiches_par_mois')->nullable();
            $table->unsignedTinyInteger('affiches_partenaires')->default(0);
            $table->boolean('affiches_impression')->default(false);
            // Conceptions faites par la plateforme : type => nombre par tournoi (null = illimité, 0 ou absent = non compris).
            $table->json('conceptions')->nullable();
        });

        // Logo de l'équipe : les visuels et les affiches le montrent déjà quand il existe.
        Schema::table('equipes', fn (Blueprint $table) => $table->string('logo')->nullable());

        Schema::create('reglages', function (Blueprint $table) {
            $table->string('cle', 60)->primary();
            $table->json('valeur');
        });

        Schema::create('partenaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 120);
            $table->string('logo')->nullable();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        // Catalogue de modèles d'affiches : la plateforme l'enrichit sans toucher au code.
        Schema::create('modeles_affiche', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 60);
            $table->string('decor', 20);
            $table->string('image')->nullable();
            // Part de la couleur de l'organisateur posée sur l'image du graphiste, en %.
            $table->unsignedTinyInteger('teinte')->default(60);
            $table->boolean('est_clair')->default(false);
            // Vide : toutes les affiches, tous les forfaits.
            $table->json('types')->nullable();
            $table->json('forfaits')->nullable();
            $table->boolean('est_actif')->default(true);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        foreach (['geometrie' => 'Géométrique', 'rayures' => 'Rayures', 'arcs' => 'Arcs', 'vagues' => 'Fond clair'] as $decor => $nom) {
            DB::table('modeles_affiche')->insert(['nom' => $nom, 'decor' => $decor, 'est_clair' => $decor === 'vagues', 'ordre' => DB::table('modeles_affiche')->count() + 1,
                'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::create('affiches', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournoi_id')->constrained('tournois')->cascadeOnDelete();
            $table->foreignId('rencontre_id')->nullable()->constrained('rencontres')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('poule_id')->nullable()->constrained('poules')->cascadeOnDelete();
            $table->string('type', 20);
            $table->foreignId('modele_affiche_id')->nullable()->constrained('modeles_affiche')->nullOnDelete();
            $table->string('cadrage', 10)->default('centre');
            $table->date('jour')->nullable();
            $table->string('titre', 80)->nullable();
            $table->string('message', 200)->nullable();
            $table->string('places', 120)->nullable();
            // Photos préparées, hors du dossier public.
            $table->json('photos')->nullable();
            $table->json('partenaires')->nullable();
            $table->timestamps();
        });

        Schema::create('codes_promo', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            // Personne ou structure qui amène des organisateurs.
            $table->string('apporteur', 120)->nullable();
            $table->string('type', 20);
            $table->unsignedInteger('valeur');
            $table->foreignId('forfait_id')->nullable()->constrained('forfaits')->nullOnDelete();
            $table->date('debut')->nullable();
            $table->date('fin')->nullable();
            $table->unsignedInteger('max_utilisations')->nullable();
            $table->boolean('est_actif')->default(true);
            $table->timestamps();
        });

        Schema::create('avantages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('code_promo_id')->nullable()->constrained('codes_promo')->nullOnDelete();
            $table->foreignId('forfait_id')->nullable()->constrained('forfaits')->nullOnDelete();
            // « code:4 », « parrain:12 », « filleul » : jamais donné deux fois.
            $table->string('cle', 60);
            $table->string('libelle');
            $table->string('type', 20);
            $table->unsignedInteger('valeur');
            $table->unsignedInteger('consomme')->default(0);
            $table->timestamp('utilise_at')->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'cle']);
        });

        Schema::create('conceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournoi_id')->constrained('tournois')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Conception offerte (code promo, parrainage) : elle ne compte pas dans le forfait.
            $table->foreignId('avantage_id')->nullable()->constrained('avantages')->nullOnDelete();
            $table->string('type', 20);
            $table->text('consigne');
            $table->string('statut', 20)->default('demandee')->index();
            $table->string('fichier')->nullable();
            $table->string('reponse', 500)->nullable();
            $table->timestamp('livree_at')->nullable();
            // Impression : jamais comprise. Prix donné par la plateforme, accepté par l'organisateur.
            $table->string('impression', 200)->nullable();
            $table->unsignedInteger('impression_prix')->nullable();
            $table->timestamp('impression_acceptee_at')->nullable();
            $table->timestamps();
        });

        $this->reglerLesForfaits();
    }

    /**
     * Point de départ décidé par la plateforme ; tout se change ensuite dans la console.
     */
    private function reglerLesForfaits(): void
    {
        $tout = array_column(Fonction::cases(), 'value');
        $sansMarque = array_values(array_diff($tout, [Fonction::MarqueBlanche->value]));

        foreach ([
            'gratuit' => ['prix' => 0, 'periode' => null, 'max_tournois_actifs' => null, 'max_staff' => 5, 'mention_plateforme' => true, 'fonctions' => $sansMarque,
                'mis_en_avant' => true, 'description' => 'Tout pour organiser votre tournoi, sans rien payer.',
                'avantages' => ['Affiches de match créées automatiquement', 'Mention de la plateforme sur vos pages, fiches et affiches'],
                'affiches_types' => ['match', 'resultat', 'programme', 'poules', 'classement', 'tableau', 'tournoi'], 'affiches_partenaires' => 6, 'affiches_impression' => false,
                'conceptions' => ['tournoi' => 0, 'match' => 0, 'poules' => 0, 'resultat' => 0, 'stars' => 0, 'partenaires' => 0, 'remerciement' => 0]],
            'pro' => ['prix' => 75000, 'periode' => 'an', 'max_tournois_actifs' => null, 'max_staff' => 15, 'mention_plateforme' => false, 'fonctions' => $tout,
                'mis_en_avant' => false, 'description' => 'Votre tournoi à vos couleurs, sans la mention de la plateforme.',
                'avantages' => ['Affiches de match, de poules et de résultats conçues pour vous', 'Votre propre adresse internet'],
                'affiches_types' => ['match', 'resultat', 'programme', 'poules', 'classement', 'tableau', 'tournoi'], 'affiches_partenaires' => 10, 'affiches_impression' => false,
                'conceptions' => ['tournoi' => null, 'match' => null, 'poules' => null, 'resultat' => null, 'stars' => 0, 'partenaires' => 0, 'remerciement' => 0]],
            'pro-max' => ['prix' => 100000, 'periode' => 'an', 'max_tournois_actifs' => null, 'max_staff' => null, 'mention_plateforme' => false, 'fonctions' => $tout,
                'mis_en_avant' => false, 'description' => 'Toute votre communication est conçue pour vous.',
                'avantages' => ['Affiches des partenaires, mur des stars et remerciements', 'Fichiers prêts à imprimer (impression non comprise)'],
                'affiches_types' => ['match', 'resultat', 'programme', 'poules', 'classement', 'tableau', 'tournoi', 'partenaires', 'remerciement'], 'affiches_partenaires' => 20, 'affiches_impression' => true,
                'conceptions' => ['tournoi' => null, 'match' => null, 'poules' => null, 'resultat' => null, 'stars' => null, 'partenaires' => null, 'remerciement' => null]],
        ] as $slug => $valeurs) {
            DB::table('forfaits')->where('slug', $slug)->update(array_map(fn (mixed $valeur): mixed => is_array($valeur) ? json_encode($valeur) : $valeur, $valeurs));
        }
    }

    public function down(): void
    {
        foreach (['conceptions', 'avantages', 'codes_promo', 'affiches', 'modeles_affiche', 'partenaires', 'reglages'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('equipes', fn (Blueprint $table) => $table->dropColumn('logo'));
        Schema::table('forfaits', fn (Blueprint $table) => $table->dropColumn(['description', 'avantages', 'mis_en_avant', 'est_visible', 'affiches_types',
            'affiches_par_mois', 'affiches_partenaires', 'affiches_impression', 'conceptions']));
    }
};
