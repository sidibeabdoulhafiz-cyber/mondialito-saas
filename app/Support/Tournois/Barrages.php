<?php

namespace App\Support\Tournois;

use App\Enums\ChoixRepechage;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Rencontre;
use App\Models\Tournoi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Matchs de barrage pour les places libres du tableau final (repris de Mondialito Sports : QualificationService,
 * choix « match de barrage ») : pour N places libres, les 2 × N meilleurs suivants s'affrontent, le meilleur contre
 * le moins bon, jamais deux équipes de la même poule quand un échange l'évite. Les vainqueurs prennent les places.
 */
final class Barrages
{
    /**
     * Nombre de barrages à jouer : une place libre = un barrage (0 si le tournoi ne départage pas par barrage).
     */
    public static function necessaires(Tournoi $tournoi): int
    {
        return $tournoi->choix_repechage === ChoixRepechage::Barrage ? Qualification::nombreDePlacesLibres($tournoi) : 0;
    }

    public static function existent(Tournoi $tournoi): bool
    {
        return $tournoi->rencontres()->duBarrage()->exists();
    }

    /**
     * @return Collection<int, Rencontre>
     */
    public static function liste(Tournoi $tournoi): Collection
    {
        return $tournoi->rencontres()->duBarrage()->with(['equipeDomicile', 'equipeExterieur'])->orderBy('ordre')->get();
    }

    /**
     * @return int nombre de barrages créés
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function creer(Tournoi $tournoi): int
    {
        if ($tournoi->statut !== StatutTournoi::EnCours) {
            throw new RegleTournoiEnfreinte('Les barrages se créent pendant le tournoi (statut « En cours »).');
        }

        $nombre = self::necessaires($tournoi);

        if ($nombre === 0) {
            throw new RegleTournoiEnfreinte('Ce tournoi n’a pas de barrage à jouer.');
        }

        if (self::existent($tournoi)) {
            throw new RegleTournoiEnfreinte('Les barrages sont déjà créés.');
        }

        if ($tournoi->rencontres()->duTableau()->exists()) {
            throw new RegleTournoiEnfreinte('Le tableau final est déjà préparé : supprimez-le d’abord.');
        }

        $suivants = Qualification::suivants($tournoi, 2 * $nombre);
        $duels = self::apparier($suivants, $nombre);

        DB::transaction(function () use ($tournoi, $duels): void {
            foreach ($duels as $i => [$domicile, $exterieur]) {
                $rencontre = new Rencontre;
                $rencontre->tournoi()->associate($tournoi);
                $rencontre->forceFill([
                    'phase' => Rencontre::PHASE_BARRAGE,
                    'ordre' => $i + 1,
                    'numero' => 'B'.($i + 1),
                    'equipe_domicile_id' => $domicile,
                    'equipe_exterieur_id' => $exterieur,
                ]);
                $rencontre->save();
            }
        });

        return $nombre;
    }

    /**
     * Supprime les barrages tant qu'aucun n'a commencé et que le tableau final n'est pas préparé.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function supprimer(Tournoi $tournoi): void
    {
        if ($tournoi->rencontres()->duTableau()->exists()) {
            throw new RegleTournoiEnfreinte('Le tableau final est préparé : supprimez-le d’abord.');
        }

        $commences = $tournoi->rencontres()->duBarrage()->where(fn ($query) => $query
            ->whereIn('statut', [StatutRencontre::EnCours->value, StatutRencontre::Termine->value])
            ->orWhereNotNull('forfait'))->exists();

        if ($commences) {
            throw new RegleTournoiEnfreinte('Des barrages ont été joués : remettez-les d’abord « à venir » pour les supprimer.');
        }

        $tournoi->rencontres()->duBarrage()->delete();
    }

    /**
     * Meilleur contre moins bon ; deux équipes de la même poule échangent leur adversaire avec un autre barrage.
     *
     * @param  list<array{0: array<string, mixed>, 1: array<string, mixed>, 2: ?string}>  $suivants  du meilleur au moins bon
     * @return list<array{0: int, 1: int}>
     */
    private static function apparier(array $suivants, int $nombre): array
    {
        $duels = [];
        for ($i = 0; $i < $nombre; $i++) {
            $duels[] = [$suivants[$i], $suivants[2 * $nombre - 1 - $i]];
        }

        $memePoule = fn (array $a, array $b): bool => $a[0]['poule']->id === $b[0]['poule']->id;

        foreach ($duels as $i => [$a, $b]) {
            if (! $memePoule($a, $b)) {
                continue;
            }

            foreach ($duels as $k => [$c, $d]) {
                if ($k !== $i && ! $memePoule($a, $d) && ! $memePoule($c, $b)) {
                    [$duels[$i][1], $duels[$k][1]] = [$d, $b];
                    break;
                }
            }
        }

        return array_map(fn (array $duel): array => [(int) $duel[0][1]['equipe']->id, (int) $duel[1][1]['equipe']->id], $duels);
    }
}
