<?php

namespace App\Support\Tournois;

use App\Enums\Fonction;
use App\Enums\StatutEquipe;
use App\Mail\RappelTirage as MailRappel;
use App\Models\EmailJournal;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\OrganisationCourante;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Rappel du tirage au sort par e-mail aux présidents des équipes inscrites ou en attente (repris de Mondialito
 * Sports). Automatique la veille (commande tirage:rappels, chaque heure) ou envoyé à la main par l'organisation.
 * Rien ne part si le forfait de l'organisation ne comprend pas les notifications.
 */
final class RappelTirage
{
    /**
     * @return array{envoyes: int, echecs: int}
     */
    public static function envoyer(Tournoi $tournoi): array
    {
        $resultat = ['envoyes' => 0, 'echecs' => 0];

        if (! $tournoi->tirage_at || ! $tournoi->organisation->aLaFonction(Fonction::Notifications)) {
            return $resultat;
        }

        $ids = $tournoi->equipes()->whereIn('statut', [StatutEquipe::Inscrite, StatutEquipe::EnAttente])->whereNotNull('president_id')->pluck('president_id')->unique();

        foreach (User::query()->whereIn('id', $ids)->whereNotNull('email')->get() as $president) {
            $mail = new MailRappel($tournoi, $president);
            $sujet = $mail->envelope()->subject;

            try {
                Mail::to($president)->send($mail);
                EmailJournal::envoye($president->email, $sujet, 'RappelTirage');
                $resultat['envoyes']++;
            } catch (Throwable $erreur) {
                report($erreur);
                EmailJournal::echec($president->email, $sujet, 'RappelTirage', $erreur);
                $resultat['echecs']++;
            }
        }

        $tournoi->forceFill(['tirage_rappel_envoye_at' => now()])->saveQuietly();

        return $resultat;
    }

    /**
     * Tournois de toutes les organisations dont le tirage a lieu dans moins de 24 h et dont le rappel automatique
     * n'est pas parti. Retourne le nombre d'e-mails envoyés.
     */
    public static function envoyerLesRappelsDuJour(): int
    {
        $organisationCourante = app(OrganisationCourante::class);
        $tournois = $organisationCourante->sansFiltre(fn () => Tournoi::query()->with('organisation')
            ->where('tirage_rappel_auto', true)->whereNull('tirage_rappel_envoye_at')
            ->whereBetween('tirage_at', [now(), now()->addDay()])->get());
        $envoyes = 0;

        foreach ($tournois as $tournoi) {
            $envoyes += $organisationCourante->pour($tournoi->organisation, fn (): int => $tournoi->tirageFait() ? 0 : self::envoyer($tournoi)['envoyes']);
        }

        return $envoyes;
    }
}
