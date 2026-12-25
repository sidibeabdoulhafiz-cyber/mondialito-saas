<?php

namespace App\Models;

use App\Enums\TypeAvantage;
use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;

/**
 * Avantage gagné par une organisation (code promo ou parrainage), jusqu'à son utilisation.
 */
class Avantage extends Model
{
    use AppartientAOrganisation;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => TypeAvantage::class, 'valeur' => 'integer', 'consomme' => 'integer', 'utilise_at' => 'datetime'];
    }
}
