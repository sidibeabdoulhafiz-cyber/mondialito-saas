<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Identifiant ULID pour les adresses publiques : le numéro de la ligne n'y paraît jamais.
 *
 * @mixin Model
 */
trait AIdentifiantPublic
{
    public static function bootAIdentifiantPublic(): void
    {
        static::creating(function (Model $model): void {
            if (blank($model->getAttribute('ulid'))) {
                $model->setAttribute('ulid', Str::lower((string) Str::ulid()));
            }
        });
    }
}
