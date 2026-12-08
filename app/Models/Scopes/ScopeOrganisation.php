<?php

namespace App\Models\Scopes;

use App\Exceptions\OrganisationNonDefinie;
use App\Support\OrganisationCourante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limite toute requête aux données de l'organisation courante.
 *
 * Fermé par défaut : sans organisation courante, la requête échoue au lieu de tout renvoyer.
 */
class ScopeOrganisation implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $courante = app(OrganisationCourante::class);

        if ($courante->filtreDesactive()) {
            return;
        }

        if (! $courante->estDefinie()) {
            throw OrganisationNonDefinie::pourRequete($model);
        }

        $builder->where($model->qualifyColumn('organisation_id'), $courante->id());
    }
}
