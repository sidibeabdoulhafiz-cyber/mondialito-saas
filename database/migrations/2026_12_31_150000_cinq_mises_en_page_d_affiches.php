<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cinq mises en page d'affiches au choix : trois pour tous les forfaits, deux de plus dès le forfait Pro. Trois affiches
 * nouvelles : l'homme du match, le bilan d'un tour terminé et le champion. Tout se change ensuite dans la console.
 */
return new class extends Migration
{
    /** Fonds du premier catalogue, remplacés par les nouvelles mises en page. */
    private const ANCIENS = ['Rayures' => 'rayures', 'Arcs' => 'arcs', 'Fond clair' => 'vagues'];

    public function up(): void
    {
        Schema::table('modeles_affiche', fn (Blueprint $table) => $table->string('composition', 20)->default('officiel')->after('nom'));

        // « journee:2 », « tableau:1 », « barrage » : le tour dont l'affiche donne les scores.
        Schema::table('affiches', function (Blueprint $table): void {
            $table->string('tour', 20)->nullable()->after('jour');
            // Homme du match : un joueur de l'effectif, sinon son nom et son équipe.
            $table->foreignId('joueur_id')->nullable()->after('rencontre_id')->constrained('joueurs')->nullOnDelete();
            $table->string('joueur_nom', 60)->nullable()->after('joueur_id');
            $table->foreignId('equipe_id')->nullable()->after('joueur_nom')->constrained('equipes')->nullOnDelete();
        });

        DB::table('modeles_affiche')->where('nom', 'Géométrique')->where('decor', 'geometrie')->update(['nom' => 'Officiel', 'ordre' => 1]);

        // Gardés dans le catalogue pour les affiches déjà faites, mais plus proposés.
        foreach (self::ANCIENS as $nom => $decor) {
            DB::table('modeles_affiche')->where('nom', $nom)->where('decor', $decor)->update(['est_actif' => false, 'ordre' => 20]);
        }

        $payants = DB::table('forfaits')->whereIn('slug', ['pro', 'pro-max'])->orderBy('ordre')->pluck('id')->all();

        foreach (['grand-titre' => ['Grand titre', true, null], 'diagonale' => ['Diagonale', false, null], 'billet' => ['Billet', false, $payants], 'stade' => ['Stade', false, $payants]] as $composition => [$nom, $clair, $forfaits]) {
            DB::table('modeles_affiche')->insert(['nom' => $nom, 'composition' => $composition, 'decor' => 'propre', 'est_clair' => $clair,
                'forfaits' => $forfaits ? json_encode($forfaits) : null, 'ordre' => DB::table('modeles_affiche')->where('ordre', '<', 20)->count() + 1, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->types(fn (array $types): array => array_values(array_unique([...$types, 'homme_du_match', 'tour', 'champion'])));
    }

    public function down(): void
    {
        $this->types(fn (array $types): array => array_values(array_diff($types, ['homme_du_match', 'tour', 'champion'])));
        DB::table('affiches')->whereIn('type', ['homme_du_match', 'tour', 'champion'])->delete();
        DB::table('modeles_affiche')->where('composition', '!=', 'officiel')->delete();
        DB::table('modeles_affiche')->where('nom', 'Officiel')->where('decor', 'geometrie')->update(['nom' => 'Géométrique']);

        foreach (self::ANCIENS as $nom => $decor) {
            DB::table('modeles_affiche')->where('nom', $nom)->where('decor', $decor)->update(['est_actif' => true]);
        }

        Schema::table('affiches', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('joueur_id');
            $table->dropConstrainedForeignId('equipe_id');
            $table->dropColumn(['tour', 'joueur_nom']);
        });
        Schema::table('modeles_affiche', fn (Blueprint $table) => $table->dropColumn('composition'));
    }

    /**
     * Les affiches nouvelles s'ouvrent aux forfaits qui ont déjà l'affiche de résultat.
     *
     * @param  callable(list<string>): list<string>  $changer
     */
    private function types(callable $changer): void
    {
        foreach (DB::table('forfaits')->whereNotNull('affiches_types')->get(['id', 'affiches_types']) as $forfait) {
            $types = json_decode($forfait->affiches_types, true) ?: [];

            if (in_array('resultat', $types, true)) {
                DB::table('forfaits')->where('id', $forfait->id)->update(['affiches_types' => json_encode($changer($types))]);
            }
        }
    }
};
