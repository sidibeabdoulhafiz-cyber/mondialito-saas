<?php

namespace App\Support\Paiements;

use App\Enums\RoleOrganisation;
use App\Models\CompteEncaissement;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Facturation\SignatureDuContrat;
use App\Support\OrganisationCourante;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Réglage du compte d'encaissement d'une organisation, par son propriétaire seulement (cahier des charges, rôles).
 */
final class Encaissement
{
    public static function peutRegler(?User $user, Organisation $organisation): bool
    {
        return $user !== null && $organisation->roleDe($user) === RoleOrganisation::Proprietaire;
    }

    public static function compte(Organisation $organisation): CompteEncaissement
    {
        return CompteEncaissement::query()->where('organisation_id', $organisation->id)->first()
            ?? (new CompteEncaissement)->forceFill(['organisation_id' => $organisation->id]);
    }

    /**
     * Une clé laissée vide garde celle déjà enregistrée.
     *
     * @param  array{moyen?: ?string, saspay_cle?: ?string, saspay_secret?: ?string, wave_lien?: ?string}  $donnees
     *
     * @throws ValidationException
     */
    public static function enregistrer(Organisation $organisation, User $par, array $donnees): CompteEncaissement
    {
        abort_unless(self::peutRegler($par, $organisation), 403);

        if (filled($donnees['moyen'] ?? null) && SignatureDuContrat::manque($organisation)) {
            throw ValidationException::withMessages(['data.moyen' => 'Signez d’abord le contrat organisateur dans « Abonnement ».']);
        }

        $compte = self::compte($organisation);
        $cle = trim((string) ($donnees['saspay_cle'] ?? ''));
        $secret = trim((string) ($donnees['saspay_secret'] ?? ''));
        $lien = LienWave::nettoyer((string) ($donnees['wave_lien'] ?? ''));

        if ($cle !== '' && preg_match('/^sk_[A-Za-z0-9_\-]{6,200}$/', $cle) !== 1) {
            throw ValidationException::withMessages(['data.saspay_cle' => 'Une clé secrète SasPay commence par « sk_ ».']);
        }

        if ($lien !== '' && ! LienWave::estAccepte($lien)) {
            throw ValidationException::withMessages(['data.wave_lien' => 'Collez le lien de paiement de votre compte Wave Business (https://pay.wave.com/…).']);
        }

        if ($cle !== '' && $cle !== $compte->saspay_cle) {
            self::oublierLesPagesOuvertes($organisation);
            $compte->forceFill(['saspay_cle' => $cle, 'teste_at' => null]);
        }

        if ($secret !== '') {
            $compte->saspay_secret = $secret;
        }

        $compte->forceFill(['moyen' => $donnees['moyen'] ?? null ?: null, 'wave_lien' => $lien ?: null]);

        if ($compte->moyen !== null && ! $compte->estPret()) {
            throw ValidationException::withMessages(['data.moyen' => match ($compte->moyen) {
                'saspay' => 'Ajoutez d’abord votre clé secrète SasPay.',
                'wave' => 'Ajoutez d’abord votre lien Wave.',
                default => 'Ce moyen n’est pas ouvert.',
            }]);
        }

        $compte->save();
        JournalAction::noter($organisation, 'paiement', 'Encaissement réglé : '.(CompteEncaissement::MOYENS[$compte->moyen] ?? 'paiement en ligne fermé').($cle !== '' ? ', nouvelle clé' : ''));

        return $compte;
    }

    /**
     * @throws ValidationException
     */
    public static function essayer(Organisation $organisation, User $par): void
    {
        abort_unless(self::peutRegler($par, $organisation), 403);
        $compte = self::compte($organisation);

        if (blank($compte->saspay_cle)) {
            throw ValidationException::withMessages(['data.saspay_cle' => 'Enregistrez d’abord votre clé secrète SasPay.']);
        }

        try {
            (new PasserelleSasPay($compte))->essayer();
        } catch (RuntimeException $erreur) {
            throw ValidationException::withMessages(['data.saspay_cle' => $erreur->getMessage()]);
        }

        $compte->forceFill(['teste_at' => now()])->save();
    }

    /**
     * Les pages ouvertes avec l'ancienne clé ne se vérifient plus avec la nouvelle : on les contrôle une dernière fois.
     */
    private static function oublierLesPagesOuvertes(Organisation $organisation): void
    {
        app(OrganisationCourante::class)->pour($organisation, function (): void {
            Paiements::verifierLesRecents();
            Paiements::oublierLesPages();
        });
    }
}
