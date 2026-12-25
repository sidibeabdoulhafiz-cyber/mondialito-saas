<?php

namespace App\Support\Facturation;

use App\Enums\RoleOrganisation;
use App\Models\Contrat;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\SignatureContrat;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Signature en ligne du contrat organisateur, demandée avant d'encaisser. Tant que la plateforme n'a publié aucun
 * contrat, rien n'est demandé.
 */
final class SignatureDuContrat
{
    public static function manque(Organisation $organisation): bool
    {
        $contrat = Contrat::enVigueur();

        return $contrat !== null && self::de($organisation, $contrat) === null;
    }

    public static function de(Organisation $organisation, Contrat $contrat): ?SignatureContrat
    {
        return SignatureContrat::query()->where('organisation_id', $organisation->id)->where('contrat_id', $contrat->id)->first();
    }

    /**
     * @throws ValidationException
     */
    public static function signer(Organisation $organisation, User $par, Contrat $contrat, string $nom, string $qualite): SignatureContrat
    {
        abort_unless($organisation->roleDe($par) === RoleOrganisation::Proprietaire, 403);

        if (! $contrat->is(Contrat::enVigueur())) {
            throw ValidationException::withMessages(['contrat' => 'Une nouvelle version vient d’être publiée : rechargez la page pour la lire.']);
        }

        if ($deja = self::de($organisation, $contrat)) {
            return $deja;
        }

        $signature = new SignatureContrat;
        $signature->forceFill(['contrat_id' => $contrat->id, 'organisation_id' => $organisation->id, 'user_id' => $par->id,
            'nom' => Str::squish($nom), 'qualite' => Str::squish($qualite), 'empreinte' => $contrat->empreinte(), 'signe_at' => now()])->save();
        JournalAction::noter($organisation, 'organisation', 'Contrat organisateur signé, version '.$contrat->version);

        return $signature;
    }
}
