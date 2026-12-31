<?php

namespace App\Support\Tournois;

use App\Enums\Fonction;
use App\Enums\StatutEquipe;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Equipe;
use App\Models\Poule;
use App\Models\Tournoi;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Poules et tirage au sort d'un tournoi « poules puis phase finale » (repris de Mondialito Sports) :
 * l'organisation crée les poules, tire les équipes inscrites au sort ou les place à la main.
 *
 * Le tirage est fait côté serveur (mélange de Fisher-Yates avec random_int) et sa trace est gardée
 * dans le tournoi : date, auteur et ordre tiré.
 */
class Poules
{
    public const MAXIMUM = 16;

    /**
     * Nombre de poules conseillé : de quoi accueillir toutes les équipes prévues.
     */
    public static function nombreConseille(Tournoi $tournoi): int
    {
        $parPoule = max(1, (int) $tournoi->equipes_par_poule);

        return max(1, min(self::MAXIMUM, (int) ceil((int) $tournoi->max_equipes / $parPoule)));
    }

    /**
     * Pourquoi les poules ne peuvent pas être modifiées (null : elles le peuvent).
     */
    public static function motifFige(Tournoi $tournoi): ?string
    {
        return match (true) {
            ! $tournoi->format?->aDesPoules() => 'Ce tournoi se joue sans poules.',
            $tournoi->statut === StatutTournoi::Brouillon => 'Ouvrez d’abord les inscriptions : les poules se font avec les équipes inscrites.',
            in_array($tournoi->statut, [StatutTournoi::Termine, StatutTournoi::Annule], true) => 'Le tournoi est '.mb_strtolower($tournoi->statut->getLabel()).' : les poules ne changent plus.',
            MatchsDePoule::ontCommence($tournoi) => 'Des matchs de poule ont été joués : les poules ne changent plus.',
            MatchsDePoule::existent($tournoi) => 'Les matchs de poule sont créés : pour changer les poules, supprimez d’abord ces matchs.',
            default => null,
        };
    }

    /**
     * Ajoute des poules, nommées avec les lettres suivantes (« Poule A », « Poule B »…).
     *
     * @return Collection<int, Poule>
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function creer(Tournoi $tournoi, int $nombre): Collection
    {
        self::verifierModifiable($tournoi);

        $existantes = $tournoi->poules()->get();

        if ($nombre < 1 || $existantes->count() + $nombre > self::MAXIMUM) {
            throw new RegleTournoiEnfreinte('Un tournoi compte au plus '.self::MAXIMUM.' poules.');
        }

        $prises = $existantes->pluck('nom')->all();
        $ordre = (int) $existantes->max('ordre');
        $creees = collect();

        foreach (range('A', 'Z') as $lettre) {
            if ($creees->count() === $nombre) {
                break;
            }

            if (in_array('Poule '.$lettre, $prises, true)) {
                continue;
            }

            $poule = new Poule(['nom' => 'Poule '.$lettre, 'ordre' => ++$ordre]);
            $poule->tournoi()->associate($tournoi);
            $poule->save();
            $creees->push($poule);
        }

        return $creees;
    }

    /**
     * Tirage au sort : toutes les équipes inscrites sont mélangées puis réparties à tour de rôle dans les poules
     * (1re tirée en Poule A, 2e en Poule B…). Les placements actuels sont remplacés.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function tirer(Tournoi $tournoi, User $par): void
    {
        self::verifierModifiable($tournoi);

        DB::transaction(function () use ($tournoi, $par): void {
            $poules = $tournoi->poules()->lockForUpdate()->get();
            $equipes = $tournoi->equipes()->where('statut', StatutEquipe::Inscrite)->orderBy('id')->get();

            if ($poules->isEmpty()) {
                throw new RegleTournoiEnfreinte('Créez d’abord les poules.');
            }

            if ($equipes->count() < 2) {
                throw new RegleTournoiEnfreinte('Il faut au moins deux équipes inscrites pour faire le tirage.');
            }

            $parPoule = (int) $tournoi->equipes_par_poule;
            $plusGrande = (int) ceil($equipes->count() / $poules->count());

            if ($parPoule > 0 && $plusGrande > $parPoule) {
                throw new RegleTournoiEnfreinte('Avec '.$poules->count().' poule'.($poules->count() > 1 ? 's' : '').', certaines auraient '
                    .$plusGrande.' équipes, plus que les '.$parPoule.' prévues : créez une poule de plus.');
            }

            $tirees = self::melanger($equipes->all());
            $ordre = [];

            $tournoi->equipes()->update(['poule_id' => null]);

            foreach ($tirees as $rang => $equipe) {
                $poule = $poules[$rang % $poules->count()];
                $equipe->poule()->associate($poule)->save();
                $ordre[] = ['equipe_id' => $equipe->id, 'nom' => $equipe->nom, 'poule' => $poule->nom];
            }

            $tournoi->forceFill(['tirage_poules' => [
                'fait_le' => now()->toIso8601String(),
                'par' => $par->name,
                'methode' => 'Tirage au sort intégral, réparti à tour de rôle dans les poules',
                'ordre' => $ordre,
            ]])->saveQuietly();
        });
    }

    /**
     * Placement à la main : une équipe inscrite rejoint une poule (elle quitte la sienne si elle en avait une).
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function placer(Equipe $equipe, Poule $poule): void
    {
        self::verifierModifiable($poule->tournoi);

        if ($equipe->tournoi_id !== $poule->tournoi_id || $equipe->statut !== StatutEquipe::Inscrite) {
            throw new RegleTournoiEnfreinte('Seule une équipe inscrite à ce tournoi peut être placée dans une poule.');
        }

        $parPoule = (int) $poule->tournoi->equipes_par_poule;

        if ($parPoule > 0 && $poule->equipes()->whereKeyNot($equipe->getKey())->count() >= $parPoule) {
            throw new RegleTournoiEnfreinte('La '.$poule->nom.' est complète : '.$parPoule.' équipes au maximum.');
        }

        $equipe->poule()->associate($poule)->save();
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    public static function retirer(Equipe $equipe): void
    {
        self::verifierModifiable($equipe->tournoi);

        $equipe->poule()->dissociate()->save();
    }

    /**
     * Supprime une poule : ses équipes ne sont plus placées.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function supprimer(Poule $poule): void
    {
        self::verifierModifiable($poule->tournoi);

        DB::transaction(function () use ($poule): void {
            $poule->tournoi->equipes()->where('poule_id', $poule->getKey())->update(['poule_id' => null]);
            $poule->delete();
        });
    }

    /**
     * Vide toutes les poules : les poules restent, aucune équipe n'y est plus placée.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function vider(Tournoi $tournoi): void
    {
        self::verifierModifiable($tournoi);

        DB::transaction(function () use ($tournoi): void {
            $tournoi->equipes()->update(['poule_id' => null]);
            $tournoi->forceFill(['tirage_poules' => null])->saveQuietly();
        });
    }

    /**
     * Équipes inscrites qui n'ont pas encore de poule.
     *
     * @return Collection<int, Equipe>
     */
    public static function equipesNonPlacees(Tournoi $tournoi): Collection
    {
        return $tournoi->equipes()->where('statut', StatutEquipe::Inscrite)->whereNull('poule_id')->orderBy('nom')->get();
    }

    /**
     * Mélange de Fisher-Yates avec un générateur cryptographique : chaque ordre a la même chance de sortir.
     *
     * @template T
     *
     * @param  list<T>  $elements
     * @return list<T>
     */
    public static function melanger(array $elements): array
    {
        for ($i = count($elements) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$elements[$i], $elements[$j]] = [$elements[$j], $elements[$i]];
        }

        return $elements;
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    private static function verifierModifiable(Tournoi $tournoi): void
    {
        $tournoi->organisation->exigerLaFonction(Fonction::TirageEtPoules);

        if ($motif = self::motifFige($tournoi)) {
            throw new RegleTournoiEnfreinte($motif);
        }
    }
}
