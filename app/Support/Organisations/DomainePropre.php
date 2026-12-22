<?php

namespace App\Support\Organisations;

use App\Enums\Fonction;
use App\Enums\StatutOrganisation;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Domaine propre d'une organisation (cahier des charges, marque blanche) : l'organisateur le demande, règle son DNS,
 * puis la plateforme l'active après contrôle. Le certificat HTTPS dépend de l'hébergement.
 */
final class DomainePropre
{
    /**
     * « https://www.Tournoi.ci/ » → « tournoi.ci ».
     */
    public static function normaliser(?string $domaine): ?string
    {
        $hote = Str::of((string) $domaine)->trim()->lower()->replaceMatches('#^https?://#', '')->before('/')->before(':')->replaceMatches('/^www\./', '')->toString();

        return $hote === '' ? null : $hote;
    }

    /**
     * @throws ValidationException
     */
    public static function demander(Organisation $organisation, User $par, ?string $domaine): void
    {
        abort_unless(Staff::peutGerer($par, $organisation) && $organisation->aLaFonction(Fonction::MarqueBlanche), 403);
        $hote = self::normaliser($domaine);

        if ($hote !== null) {
            $plateforme = (string) config('app.domaine');

            if (! preg_match('/^(?=.{4,190}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $hote) || $hote === $plateforme || str_ends_with($hote, '.'.$plateforme)) {
                throw ValidationException::withMessages(['domaine' => 'Indiquez un domaine qui vous appartient, comme tournoi-exemple.ci.']);
            }

            if (Organisation::query()->where('domaine', $hote)->whereKeyNot($organisation->getKey())->exists()) {
                throw ValidationException::withMessages(['domaine' => 'Ce domaine est déjà utilisé.']);
            }
        }

        if ($hote !== $organisation->domaine) {
            $organisation->forceFill(['domaine' => $hote, 'domaine_active_at' => null])->save();
        }
    }

    public static function activer(Organisation $organisation, User $par): void
    {
        abort_unless($par->estSuperAdmin() && $organisation->domaine !== null, 403);
        $organisation->forceFill(['domaine_active_at' => now()])->save();
    }

    /**
     * Organisation servie par une adresse, si son domaine est actif et compris dans son forfait.
     */
    public static function organisation(string $hote): ?Organisation
    {
        $organisation = Organisation::query()->where('domaine', self::normaliser($hote))->whereNotNull('domaine_active_at')
            ->where('statut', '!=', StatutOrganisation::EnAttente)->first();

        return $organisation?->aLaFonction(Fonction::MarqueBlanche) ? $organisation : null;
    }
}
