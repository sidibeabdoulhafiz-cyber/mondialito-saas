<?php

namespace App\Support\Affiches;

use App\Enums\StatutRencontre;
use App\Enums\SystemeCroisement;
use App\Enums\TypeAffiche;
use App\Models\Affiche;
use App\Models\Equipe;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Tournois\Classement;
use App\Support\Tournois\PhaseFinale;
use App\Support\Tournois\TableauPersonnalise;
use Illuminate\Support\Collection;

/**
 * Ce que montrent les affiches en liste : seulement ce qui est publié.
 */
final class Contenu
{
    /**
     * @return Collection<int, Rencontre>
     */
    public static function programme(Affiche $affiche): Collection
    {
        if ($affiche->exemple) {
            return $affiche->exemple->programme();
        }

        return $affiche->tournoi->rencontres()->publies()->with(['equipeDomicile', 'equipeExterieur'])
            ->where('statut', '!=', StatutRencontre::Annule->value)
            ->when($affiche->poule_id, fn ($query) => $query->where('poule_id', $affiche->poule_id))
            ->when($affiche->jour, fn ($query) => $query->whereDate('date_heure', $affiche->jour), fn ($query) => $query->whereNotNull('date_heure'))
            ->orderBy('date_heure')->orderBy('numero')->get();
    }

    /**
     * @return Collection<int, Poule>
     */
    public static function poules(Affiche $affiche): Collection
    {
        if ($affiche->exemple) {
            return $affiche->exemple->poules();
        }

        return Poule::query()->where('tournoi_id', $affiche->tournoi_id)->when($affiche->poule_id, fn ($query) => $query->whereKey($affiche->poule_id))
            ->with('equipes')->has('equipes')->orderBy('ordre')->orderBy('id')->get();
    }

    /**
     * Classement d'une poule, ligne par ligne.
     *
     * @return list<array<string, mixed>>
     */
    public static function classement(Affiche $affiche, Poule $poule): array
    {
        return $affiche->exemple ? $affiche->exemple->classement($poule) : Classement::dePoule($poule);
    }

    /**
     * Tours dont tous les matchs publiés sont joués : une journée de poules, les barrages, un tour du tableau final.
     *
     * @return array<string, array{nom: string, matchs: Collection<int, Rencontre>}>
     */
    public static function toursTermines(Tournoi $tournoi): array
    {
        return $tournoi->rencontres()->publies()->with(['equipeDomicile', 'equipeExterieur', 'poule'])
            ->where('statut', '!=', StatutRencontre::Annule->value)
            ->orderBy('tour')->orderBy('journee')->orderBy('est_petite_finale')->orderBy('ordre')->orderBy('date_heure')->orderBy('id')->get()
            ->groupBy(fn (Rencontre $rencontre): string => match (true) {
                $rencontre->estDuTableau() => 'tableau:'.$rencontre->tour,
                $rencontre->estDuBarrage() => 'barrage',
                default => 'journee:'.(int) $rencontre->journee,
            })
            ->filter(fn (Collection $matchs): bool => $matchs->every(fn (Rencontre $rencontre): bool => $rencontre->statut === StatutRencontre::Termine && $rencontre->score() !== null))
            ->map(fn (Collection $matchs, string $cle): array => ['nom' => match (true) {
                $matchs->first()->estDuTableau() => PhaseFinale::nomDuTour($matchs),
                $cle === 'barrage' => 'Barrages',
                $cle === 'journee:0' => 'Phase de poules',
                default => ($journee = (int) $matchs->first()->journee) === 1 ? '1re journée' : $journee.'e journée',
            }, 'matchs' => $matchs->values()])->all();
    }

    /**
     * Le tour choisi pour cette affiche, ou null s'il n'est plus terminé.
     *
     * @return array{nom: string, matchs: Collection<int, Rencontre>}|null
     */
    public static function tour(Affiche $affiche): ?array
    {
        return $affiche->exemple ? $affiche->exemple->tour() : (self::toursTermines($affiche->tournoi)[(string) $affiche->tour] ?? null);
    }

    /**
     * Tours du tableau final, chaque match à sa place : deux matchs voisins mènent au même match du tour suivant.
     *
     * @return list<list<?Rencontre>>
     */
    public static function tableau(Affiche $affiche): array
    {
        if ($affiche->exemple) {
            return $affiche->exemple->tableau();
        }

        $tournoi = $affiche->tournoi;
        $tours = PhaseFinale::tours($tournoi, publiesSeulement: true)
            ->map(fn (Collection $matchs): array => $matchs->where('est_petite_finale', false)->sortBy('ordre')->values()->all())->values()->all();
        $premier = count($tours[0] ?? []);

        if ($premier < 2 || $premier > 8 || ($premier & ($premier - 1)) !== 0) {
            return [];
        }

        // De la finale vers le premier tour, selon les croisements du tournoi.
        $ordre = [0];
        $places = [(int) log($premier, 2) => $ordre];

        for ($tour = (int) log($premier, 2) - 1; $tour >= 0; $tour--) {
            $paires = $tournoi->systeme_croisement === SystemeCroisement::Personnalise ? TableauPersonnalise::pairesTour($tournoi->tableau_final, $tour) : null;
            $ordre = collect($ordre)->flatMap(fn (int $i): array => isset($paires[$i]) ? [$paires[$i][0] - 1, $paires[$i][1] - 1] : [2 * $i, 2 * $i + 1])->all();
            $places[$tour] = $ordre;
        }

        ksort($places);

        return array_map(fn (array $rangs, int $tour): array => array_map(fn (int $rang): ?Rencontre => $tours[$tour][$rang] ?? null, $rangs), $places, array_keys($places));
    }

    /**
     * Le champion enregistré, sinon le vainqueur de la finale jouée.
     */
    public static function champion(Tournoi $tournoi): ?Equipe
    {
        if ($tournoi->champion) {
            return $tournoi->champion;
        }

        $dernier = PhaseFinale::tours($tournoi, publiesSeulement: true)->last()?->where('est_petite_finale', false);
        $finale = $dernier?->count() === 1 ? $dernier->first() : null;
        $vainqueur = $finale?->vainqueurId();

        return $vainqueur === null ? null : ($vainqueur === (int) $finale->equipe_domicile_id ? $finale->equipeDomicile : $finale->equipeExterieur);
    }

    /**
     * Pourquoi l'affiche serait vide, ou null.
     */
    public static function manque(Affiche $affiche): ?string
    {
        return match ($affiche->type) {
            TypeAffiche::Tour => self::tour($affiche) === null ? 'Aucun tour terminé pour ce choix : il faut le score de tous ses matchs.' : null,
            TypeAffiche::HommeDuMatch => blank($affiche->nomDuJoueur()) || ! $affiche->equipeDuJoueur() ? 'Choisissez l’homme du match, ou écrivez son nom et son équipe.' : null,
            TypeAffiche::Champion => self::champion($affiche->tournoi) === null ? 'Le champion n’est pas encore connu.' : null,
            TypeAffiche::Programme => self::programme($affiche)->isEmpty() ? 'Aucun match publié avec une date pour ce choix.' : null,
            TypeAffiche::Poules, TypeAffiche::Classement => match (true) {
                self::poules($affiche)->isEmpty() => 'Les équipes ne sont pas encore placées dans les poules.',
                self::poules($affiche)->count() > 8 => 'Plus de 8 poules : choisissez une seule poule par affiche.',
                default => null,
            },
            TypeAffiche::Tableau => self::tableau($affiche) === [] ? 'Il faut un tableau final publié, des huitièmes aux demi-finales.' : null,
            default => null,
        };
    }
}
