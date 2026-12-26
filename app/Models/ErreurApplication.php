<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Erreur du site, regroupée par endroit du code : une ligne, un compteur.
 */
class ErreurApplication extends Model
{
    protected $table = 'erreurs_application';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['derniere_at' => 'datetime', 'alerte_at' => 'datetime', 'resolue_at' => 'datetime', 'nombre' => 'integer'];
    }
}
