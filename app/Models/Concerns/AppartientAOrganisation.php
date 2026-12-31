<?php

namespace App\Models\Concerns;

use App\Exceptions\OrganisationNonDefinie;
use App\Models\Organisation;
use App\Models\Scopes\ScopeOrganisation;
use App\Support\OrganisationCourante;
use App\Support\Organisations\Assistance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * À utiliser sur chaque modèle métier : sa table porte une colonne organisation_id.
 *
 * - toute lecture est filtrée sur l'organisation courante ;
 * - toute création reçoit l'organisation courante ;
 * - écrire pour une autre organisation que la courante est refusé.
 *
 * @mixin Model
 */
trait AppartientAOrganisation
{
    public static function bootAppartientAOrganisation(): void
    {
        static::addGlobalScope(new ScopeOrganisation);

        static::saving(function (Model $model): void {
            $courante = app(OrganisationCourante::class);

            if ($courante->filtreDesactive()) {
                if ($model->getAttribute('organisation_id') === null) {
                    throw OrganisationNonDefinie::pourEcriture($model);
                }

                return;
            }

            if (! $courante->estDefinie()) {
                throw OrganisationNonDefinie::pourEcriture($model);
            }

            if ($model->getAttribute('organisation_id') === null) {
                $model->setAttribute('organisation_id', $courante->id());
            }

            if ((int) $model->getAttribute('organisation_id') !== $courante->id()) {
                throw OrganisationNonDefinie::autreOrganisation($model);
            }
        });

        // Ce que la plateforme change en aidant une organisation laisse une trace dans son journal.
        static::saved(fn (Model $model) => Assistance::tracer($model));
        static::deleted(fn (Model $model) => Assistance::tracer($model, supprime: true));
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
