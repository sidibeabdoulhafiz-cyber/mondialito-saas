<?php

namespace App\Models;

use App\Models\Concerns\ADesImages;
use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Partenaire (sponsor) d'une organisation : son nom et son logo se placent sur les affiches.
 */
#[Fillable(['nom', 'logo', 'ordre'])]
class Partenaire extends Model
{
    use ADesImages, AppartientAOrganisation;

    private const COLONNES_IMAGES = ['logo'];
}
