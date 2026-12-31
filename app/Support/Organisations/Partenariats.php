<?php

namespace App\Support\Organisations;

use App\Models\JournalAction;
use App\Models\OffrePartenaire;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Facturation\Facturation;
use App\Support\OrganisationCourante;
use Illuminate\Validation\ValidationException;

/**
 * Une organisation profite de l'offre d'un partenaire : le code et le lien s'ouvrent, et la plateforme sait qui en profite.
 */
final class Partenariats
{
    /**
     * @throws ValidationException
     */
    public static function profiter(Organisation $organisation, User $par, int $offre): OffrePartenaire
    {
        abort_unless(Facturation::peutPayer($par, $organisation), 403);
        $offre = OffrePartenaire::query()->enCours()->pour($organisation)->find($offre)
            ?? throw ValidationException::withMessages(['offre' => 'Cette offre n’est plus disponible.']);

        if ($offre->organisations()->syncWithoutDetaching([$organisation->id => ['user_id' => $par->id]])['attached'] !== []) {
            app(OrganisationCourante::class)->pour($organisation, fn () => JournalAction::noter($organisation, 'organisation', 'Offre partenaire ouverte : '.$offre->partenaire.', '.$offre->titre));
        }

        return $offre;
    }
}
