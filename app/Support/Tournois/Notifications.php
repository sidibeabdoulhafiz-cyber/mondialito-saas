<?php

namespace App\Support\Tournois;

use App\Enums\Fonction;
use App\Mail\ProgrammeEquipe;
use App\Models\EmailJournal;
use App\Models\Equipe;
use App\Models\Rencontre;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Prévient les présidents par e-mail (repris de Mondialito Sports) : les rencontres de leur équipe (adversaire,
 * date, heure, terrain s'ils sont connus). Un échec d'envoi est noté dans le journal des e-mails, sans bloquer.
 * Rien ne part si le forfait de l'organisation ne comprend pas les notifications.
 */
final class Notifications
{
    /**
     * Programme d'une sélection de matchs (après programmation ou publication du tableau).
     *
     * @param  Collection<int, Rencontre>  $rencontres
     * @return array{envoyes: int, echecs: int}
     */
    public static function matchs(Collection $rencontres, string $contexte): array
    {
        $resultat = ['envoyes' => 0, 'echecs' => 0];
        $rencontres = $rencontres->filter(fn (Rencontre $rencontre): bool => $rencontre->est_publie)->values();

        if ($rencontres->isEmpty() || ! $rencontres->first()->tournoi->organisation->aLaFonction(Fonction::Notifications)) {
            return $resultat;
        }

        $rencontres->loadMissing(['equipeDomicile', 'equipeExterieur']);
        $ids = $rencontres->flatMap(fn (Rencontre $rencontre): array => [$rencontre->equipe_domicile_id, $rencontre->equipe_exterieur_id])->filter()->unique();

        foreach (Equipe::query()->with(['president', 'tournoi', 'organisation'])->whereIn('id', $ids)->get() as $equipe) {
            $siens = $rencontres->filter(fn (Rencontre $rencontre): bool => in_array($equipe->id, [(int) $rencontre->equipe_domicile_id, (int) $rencontre->equipe_exterieur_id], true))
                ->sortBy(fn (Rencontre $rencontre): string => (string) $rencontre->date_heure)->values();
            self::un($equipe, $siens, $contexte, $resultat);
        }

        return $resultat;
    }

    /**
     * Texte de la notification à l'organisateur après l'envoi.
     *
     * @param  array{envoyes: int, echecs: int}  $resultat
     */
    public static function bilan(array $resultat): string
    {
        return $resultat['envoyes'].' e-mail(s) envoyé(s) aux présidents'
            .($resultat['echecs'] ? ', '.$resultat['echecs'].' échec(s) (voir le journal des e-mails)' : '').'.';
    }

    /**
     * @param  Collection<int, Rencontre>  $matchs
     * @param  array{envoyes: int, echecs: int}  $resultat
     */
    private static function un(Equipe $equipe, Collection $matchs, string $contexte, array &$resultat): void
    {
        $president = $equipe->president;

        if (! $president?->email) {
            return;
        }

        $mail = new ProgrammeEquipe($equipe, $matchs, $contexte);
        $sujet = $mail->envelope()->subject;

        try {
            Mail::to($president)->send($mail);
            EmailJournal::envoye($president->email, $sujet, 'ProgrammeEquipe');
            $resultat['envoyes']++;
        } catch (Throwable $erreur) {
            report($erreur);
            EmailJournal::echec($president->email, $sujet, 'ProgrammeEquipe', $erreur);
            $resultat['echecs']++;
        }
    }
}
