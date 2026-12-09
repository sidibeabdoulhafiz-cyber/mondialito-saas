<?php

namespace Tests\Fixtures;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modèle métier minimal, pour tester le filtre par organisation avant l'arrivée des vrais modules.
 */
class DonneeMetier extends Model
{
    use AppartientAOrganisation;

    protected $table = 'donnees_metier_test';

    protected $guarded = [];

    public static function creerTable(): void
    {
        Schema::create('donnees_metier_test', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('libelle');
            $table->timestamps();
        });
    }
}
