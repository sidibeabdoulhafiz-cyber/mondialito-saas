<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;

/**
 * Ligne d'une facture. Sa clé empêche de facturer deux fois la même chose.
 */
class FactureLigne extends Model
{
    use AppartientAOrganisation;

    public $timestamps = false;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['montant' => 'integer'];
    }
}
