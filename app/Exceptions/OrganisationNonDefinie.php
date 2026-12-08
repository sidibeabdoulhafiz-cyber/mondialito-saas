<?php

namespace App\Exceptions;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Une donnée métier a été lue ou écrite sans organisation courante, ou pour une autre organisation.
 */
class OrganisationNonDefinie extends LogicException
{
    public static function pourRequete(Model $model): self
    {
        return new self(sprintf(
            'Aucune organisation courante pour interroger [%s]. Définissez-la avec OrganisationCourante, ou utilisez sansFiltre() pour un traitement de plateforme.',
            $model::class,
        ));
    }

    public static function pourEcriture(Model $model): self
    {
        return new self(sprintf(
            'Impossible d\'enregistrer [%s] : aucune organisation courante ni organisation_id renseigné.',
            $model::class,
        ));
    }

    public static function autreOrganisation(Model $model): self
    {
        return new self(sprintf(
            'Impossible d\'enregistrer [%s] pour une autre organisation que l\'organisation courante.',
            $model::class,
        ));
    }
}
