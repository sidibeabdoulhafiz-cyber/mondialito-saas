<?php

namespace App\Support\Ventes;

use App\Enums\RoleOrganisation;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\User;
use App\Models\VerificationIdentite;
use App\Support\OrganisationCourante;
use App\Support\Organisations\DemandeAcces;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Vérification d'identité avant un retrait. Les photos de la pièce s'effacent dès que la plateforme a décidé : seuls
 * restent le nom, le type de pièce et la décision.
 */
final class Identite
{
    public static function derniere(Organisation $organisation): ?VerificationIdentite
    {
        return app(OrganisationCourante::class)->pour($organisation, fn (): ?VerificationIdentite => VerificationIdentite::query()->latest('id')->first());
    }

    /**
     * L'identité vérifiée est celle du propriétaire actuel : elle se refait si l'organisation change de mains.
     */
    public static function estVerifiee(Organisation $organisation): bool
    {
        $verification = self::derniere($organisation);
        $user = $verification?->statut === 'acceptee' ? $verification->user : null;

        return $user !== null && $organisation->roleDe($user) === RoleOrganisation::Proprietaire;
    }

    /**
     * @throws ValidationException
     */
    public static function envoyer(Organisation $organisation, User $par, string $nom, string $piece, UploadedFile $recto, ?UploadedFile $verso): VerificationIdentite
    {
        abort_unless($organisation->roleDe($par) === RoleOrganisation::Proprietaire, 403);
        self::exiger(isset(VerificationIdentite::PIECES[$piece]), 'Choisissez une pièce d’identité.');
        self::exiger(self::derniere($organisation)?->statut !== 'en_attente', 'Votre pièce est déjà en cours de vérification.');
        self::exiger(! self::estVerifiee($organisation), 'Votre identité est déjà vérifiée.');

        foreach (array_filter([$recto, $verso]) as $fichier) {
            $image = @getimagesize($fichier->getRealPath());
            self::exiger($image && in_array($image[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true), 'Envoyez une photo lisible, en JPG, PNG ou WebP.');
        }

        $verification = app(OrganisationCourante::class)->pour($organisation, function () use ($par, $nom, $piece, $recto, $verso): VerificationIdentite {
            $verification = new VerificationIdentite;
            $verification->forceFill(['user_id' => $par->id, 'nom' => Str::squish($nom), 'piece' => $piece,
                'recto' => $recto->store('identites', 'local'), 'verso' => $verso?->store('identites', 'local') ?: null, 'statut' => 'en_attente'])->save();

            return $verification;
        });
        JournalAction::noter($organisation, 'organisation', 'Pièce d’identité envoyée à la plateforme');
        DemandeAcces::prevenirLaPlateforme('Identité à vérifier : '.$organisation->nom, ['Une pièce d’identité attend votre vérification.'], '/plateforme/identites');

        return $verification;
    }

    /**
     * @throws ValidationException
     */
    public static function decider(VerificationIdentite $verification, User $par, bool $accepter, ?string $motif = null): void
    {
        abort_unless($par->estSuperAdmin(), 403);
        self::exiger($accepter || filled($motif), 'Indiquez le motif du refus.');
        $organisation = Organisation::query()->findOrFail($verification->organisation_id);
        $photos = array_filter([$verification->recto, $verification->verso]);

        $pris = app(OrganisationCourante::class)->pour($organisation, fn (): int => VerificationIdentite::query()->whereKey($verification->id)->where('statut', 'en_attente')
            ->update(['statut' => $accepter ? 'acceptee' : 'refusee', 'motif' => $accepter ? null : trim((string) $motif), 'decide_par' => $par->id, 'decide_at' => now(), 'recto' => null, 'verso' => null]));
        self::exiger($pris === 1, 'Cette pièce est déjà traitée.');
        Storage::disk('local')->delete($photos);

        JournalAction::noter($organisation, 'organisation', $accepter ? 'Identité vérifiée par la plateforme' : 'Pièce d’identité refusée par la plateforme');
        DemandeAcces::prevenirLOrganisateur($organisation, $accepter ? 'Votre identité est vérifiée' : 'Pièce d’identité à renvoyer', [
            $accepter ? 'Vous pouvez demander un retrait depuis votre portefeuille.' : trim((string) $motif).' Envoyez une nouvelle photo depuis votre portefeuille.',
            'Les photos de votre pièce ont été effacées.',
        ]);
    }

    private static function exiger(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['identite' => $message]);
        }
    }
}
