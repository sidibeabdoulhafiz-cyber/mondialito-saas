<?php

namespace App\Support\Equipes;

use App\Enums\Fonction;
use App\Enums\StatutEquipe;
use App\Enums\StatutTournoi;
use App\Mail\PlaceLiberee;
use App\Models\EmailJournal;
use App\Models\Equipe;
use App\Models\Tournoi;
use App\Support\OrganisationCourante;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Liste d'attente d'un tournoi complet (cahier des charges, absente de Mondialito Sports) : dans l'ordre d'inscription,
 * la première équipe prend la place qui se libère et son président est prévenu.
 */
final class ListeAttente
{
    /**
     * Donne les places libres aux premières équipes de la liste, tant que les inscriptions sont ouvertes.
     */
    public static function avancer(Tournoi $tournoi): void
    {
        app(OrganisationCourante::class)->pour($tournoi->organisation, fn () => DB::transaction(function () use ($tournoi): void {
            $tournoi = Tournoi::query()->whereKey($tournoi->id)->lockForUpdate()->first();   // une place, une équipe

            if ($tournoi?->statut !== StatutTournoi::Ouvert || ($places = $tournoi->placesRestantes()) === 0) {
                return;
            }

            foreach ($tournoi->equipes()->where('statut', StatutEquipe::ListeAttente)->oldest('id')->limit($places)->get() as $equipe) {
                $equipe->changerStatut(StatutEquipe::EnAttente);
                DB::afterCommit(fn () => self::prevenir($equipe));
            }
        }));
    }

    /**
     * Rang de l'équipe dans la liste, à partir de 1.
     */
    public static function rang(Equipe $equipe): int
    {
        return 1 + Equipe::query()->where('tournoi_id', $equipe->tournoi_id)->where('statut', StatutEquipe::ListeAttente)->where('id', '<', $equipe->id)->count();
    }

    /**
     * Un e-mail qui ne part pas ne bloque rien : l'espace du président montre la place.
     */
    private static function prevenir(Equipe $equipe): void
    {
        $equipe->load(['president', 'tournoi', 'organisation']);
        $president = $equipe->president;

        if (! $president?->email || ! $equipe->organisation->aLaFonction(Fonction::Notifications)) {
            return;
        }

        $mail = new PlaceLiberee($equipe);
        $sujet = $mail->envelope()->subject;

        try {
            Mail::to($president)->send($mail);
            EmailJournal::envoye($president->email, $sujet, 'PlaceLiberee');
        } catch (Throwable $erreur) {
            report($erreur);
            EmailJournal::echec($president->email, $sujet, 'PlaceLiberee', $erreur);
        }
    }
}
