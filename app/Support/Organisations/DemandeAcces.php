<?php

namespace App\Support\Organisations;

use App\Enums\NiveauOrganisation;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Mail\MessagePlateforme;
use App\Models\Organisation;
use App\Models\Reglage;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Demande d'accès organisateur et niveaux (cahier des charges) :
 *  - l'organisation créée présente son projet ; la plateforme l'accepte ou la refuse avec un motif, et l'organisateur
 *    peut alors corriger puis renvoyer sa demande ;
 *  - une organisation active est « basique » ; elle demande le niveau « vérifié », accordé après contrôle.
 */
final class DemandeAcces
{
    /**
     * L'espace s'ouvre-t-il sans attendre la plateforme ? Au-delà d'un petit nombre par compte, elle décide.
     */
    public static function ouvertureImmediate(User $createur): bool
    {
        $regle = Reglage::lire('inscription');

        return $regle['immediate'] && $createur->organisations()->wherePivot('role', RoleOrganisation::Proprietaire->value)->count() < (int) $regle['maximum'];
    }

    /**
     * Prévient les super administrateurs. Un e-mail en échec ne bloque jamais la demande.
     */
    public static function annoncer(Organisation $organisation): void
    {
        $ouverte = $organisation->statut === StatutOrganisation::Active;
        self::prevenirLaPlateforme(($ouverte ? 'Nouvelle organisation : ' : 'Demande d’accès : ').$organisation->nom, [
            $organisation->nom.($organisation->ville ? ' ('.$organisation->ville.')' : '').($ouverte ? ' vient d’ouvrir son espace.' : ' demande son accès organisateur.'),
            (string) $organisation->presentation,
        ]);
    }

    /**
     * @throws ValidationException
     */
    public static function refuser(Organisation $organisation, User $par, string $motif): void
    {
        abort_unless($par->estSuperAdmin(), 403);
        self::exiger($organisation->statut === StatutOrganisation::EnAttente, 'Seule une organisation en attente se refuse.');

        $organisation->forceFill(['acces_refuse_at' => now(), 'acces_reponse' => trim($motif)])->save();
        self::prevenirLOrganisateur($organisation, 'Votre demande d’accès est à compléter', [
            'Votre demande pour '.$organisation->nom.' n’est pas encore acceptée : '.$organisation->acces_reponse,
            'Corrigez votre présentation, puis renvoyez votre demande.',
        ]);
    }

    /**
     * @throws ValidationException
     */
    public static function renvoyer(Organisation $organisation, User $par, string $presentation): void
    {
        abort_unless(Staff::peutGerer($par, $organisation), 403);
        self::exiger($organisation->statut === StatutOrganisation::EnAttente && $organisation->acces_refuse_at !== null, 'Votre demande est déjà en cours d’examen.');

        $organisation->forceFill(['presentation' => trim($presentation), 'acces_refuse_at' => null, 'acces_reponse' => null])->save();
        self::annoncer($organisation);
    }

    /**
     * Ce qui manque au profil avant de demander le niveau vérifié.
     *
     * @return list<string>
     */
    public static function manquesPourLaVerification(Organisation $organisation): array
    {
        return array_keys(array_filter([
            'le téléphone' => blank($organisation->telephone),
            'l’e-mail de contact' => blank($organisation->email),
            'la ville' => blank($organisation->ville),
            'le logo' => blank($organisation->logo),
        ]));
    }

    /**
     * @throws ValidationException
     */
    public static function demanderLaVerification(Organisation $organisation, User $par, string $message): void
    {
        abort_unless(Staff::peutGerer($par, $organisation), 403);
        self::exiger($organisation->statut === StatutOrganisation::Active, 'Votre accès doit d’abord être accepté par la plateforme.');
        self::exiger($organisation->niveau === NiveauOrganisation::Basique, 'Votre organisation est déjà vérifiée.');
        self::exiger($organisation->verification_demandee_at === null, 'Votre demande est déjà en cours d’examen.');
        $manques = self::manquesPourLaVerification($organisation);
        self::exiger($manques === [], 'Complétez d’abord votre profil : '.implode(', ', $manques).'.');

        $organisation->forceFill(['verification_demandee_at' => now(), 'verification_message' => trim($message), 'verification_reponse' => null])->save();
        self::prevenirLaPlateforme('Demande de niveau vérifié : '.$organisation->nom, [(string) $organisation->verification_message]);
    }

    /**
     * Accorde ou refuse le niveau demandé.
     *
     * @throws ValidationException
     */
    public static function deciderLaVerification(Organisation $organisation, User $par, bool $accorder, ?string $reponse = null): void
    {
        abort_unless($par->estSuperAdmin(), 403);
        self::exiger($organisation->verification_demandee_at !== null, 'Cette organisation n’a pas demandé la vérification.');

        $organisation->forceFill([
            'niveau' => $accorder ? NiveauOrganisation::Verifie : NiveauOrganisation::Basique,
            'verifie_at' => $accorder ? now() : null,
            'verification_demandee_at' => null,
            'verification_reponse' => filled($reponse) ? trim($reponse) : null,
        ])->save();
        self::prevenirLOrganisateur($organisation, $accorder ? 'Votre organisation est vérifiée' : 'Votre demande de vérification n’est pas acceptée', array_values(array_filter([
            $accorder ? 'Le badge « Organisateur vérifié » s’affiche maintenant sur vos pages publiques.' : 'Vous gardez le niveau basique et pouvez refaire une demande.',
            $organisation->verification_reponse,
        ])));
    }

    public static function retirerLeNiveau(Organisation $organisation, User $par, string $motif): void
    {
        abort_unless($par->estSuperAdmin(), 403);

        $organisation->forceFill(['niveau' => NiveauOrganisation::Basique, 'verifie_at' => null, 'verification_reponse' => trim($motif)])->save();
    }

    /**
     * Sans bouton, le message ne mène nulle part : l'espace d'une organisation suspendue ne s'ouvre plus.
     *
     * @param  list<string>  $lignes
     */
    public static function prevenirLOrganisateur(Organisation $organisation, string $sujet, array $lignes, ?string $bouton = 'Ouvrir mon espace'): void
    {
        $proprietaire = Moderation::proprietaire($organisation);

        if ($proprietaire) {
            rescue(fn () => Mail::to($proprietaire->email)->send(new MessagePlateforme($sujet, $lignes, Filament::getPanel('organisateur')->getUrl($organisation), $bouton)));
        }
    }

    /**
     * @param  list<string>  $lignes
     */
    public static function prevenirLaPlateforme(string $sujet, array $lignes, string $chemin = '/plateforme/organisations'): void
    {
        foreach (User::query()->superAdminsActifs()->pluck('email') as $email) {
            rescue(fn () => Mail::to($email)->send(new MessagePlateforme($sujet, array_values(array_filter($lignes)), url($chemin), 'Ouvrir la console')));
        }
    }

    private static function exiger(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['demande' => $message]);
        }
    }
}
