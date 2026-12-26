<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLONNES = [
        'tournois' => ['logo', 'photo_couverture'],
        'votes' => ['image'],
        'vote_candidats' => ['photo'],
        'offres_billets' => ['image'],
        'actualites' => ['image'],
        'annonces' => ['image'],
    ];

    /**
     * Images de Mondialito Sports qui manquaient encore.
     */
    public function up(): void
    {
        foreach (self::COLONNES as $nom => $colonnes) {
            Schema::table($nom, function (Blueprint $table) use ($colonnes): void {
                foreach ($colonnes as $colonne) {
                    $table->string($colonne)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLONNES as $nom => $colonnes) {
            Schema::table($nom, fn (Blueprint $table) => $table->dropColumn($colonnes));
        }
    }
};
