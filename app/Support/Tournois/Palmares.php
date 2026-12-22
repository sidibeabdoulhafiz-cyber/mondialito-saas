<?php

namespace App\Support\Tournois;

use App\Enums\StatutEquipe;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeBut;
use App\Models\But;
use App\Models\Distinction;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Equipes\Effectif;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Palmarès (repris de Mondialito Sports : PalmaresService).
 * - Les distinctions sont PROPOSÉES à partir des résultats réels (champion, finaliste, 3e, meilleur(s) buteur(s)),
 *   puis VALIDÉES par l'organisation : seules les validées s'affichent sur le site.
 */
final class Palmares
{
    /**
     * Propose les distinctions qui découlent des résultats. N'écrase jamais une distinction existante.
     * Retourne le nombre créé.
     */
    public static function proposer(Tournoi $tournoi): int
    {
        $creees = 0;
        $ajouter = function (string $type, ?int $equipe, ?int $joueur = null, ?string $valeur = null, int $ordre = 0) use ($tournoi, &$creees): void {
            if (! $equipe && ! $joueur) {
                return;
            }

            $existe = Distinction::query()->where('tournoi_id', $tournoi->id)->where('type', $type)
                ->when($joueur, fn ($query) => $query->where('joueur_id', $joueur), fn ($query) => $query->where('equipe_id', $equipe))->exists();

            if (! $existe) {
                Distinction::query()->create(['tournoi_id' => $tournoi->id, 'type' => $type, 'equipe_id' => $equipe, 'joueur_id' => $joueur, 'valeur' => $valeur, 'ordre' => $ordre]);
                $creees++;
            }
        };

        $tours = PhaseFinale::tours($tournoi);
        $dernier = $tours->last();
        $finale = $dernier?->where('est_petite_finale', false)->count() === 1 ? $dernier->firstWhere('est_petite_finale', false) : null;
        $finaleJouee = $finale && $finale->statut === StatutRencontre::Termine && $finale->vainqueurId();

        $ajouter('champion', $tournoi->champion_id ?: ($finaleJouee ? $finale->vainqueurId() : null), ordre: 1);

        if ($finaleJouee) {
            $ajouter('finaliste', $finale->perdantId(), ordre: 2);
        }

        $petite = $dernier?->firstWhere('est_petite_finale', true);
        $ajouter('troisieme', $petite && $petite->statut === StatutRencontre::Termine ? $petite->vainqueurId() : null, ordre: 3);

        foreach (self::meilleursButeurs($tournoi) as $buteur) {
            $ajouter('meilleur_buteur', $buteur->equipe_id, $buteur->joueur_id, $buteur->buts.' but'.($buteur->buts > 1 ? 's' : ''), 4);
        }

        return $creees;
    }

    /**
     * Joueur(s) en tête du classement des buteurs (hors contre son camp ; égalité : tous).
     *
     * @return Collection<int, object{joueur_id: int, equipe_id: int, buts: int}>
     */
    public static function meilleursButeurs(Tournoi $tournoi): Collection
    {
        $lignes = But::query()->join('rencontres', 'rencontres.id', '=', 'buts.rencontre_id')
            ->where('rencontres.tournoi_id', $tournoi->id)->where('buts.type', '!=', TypeBut::ContreSonCamp->value)
            ->whereNotIn('buts.joueur_id', Joueur::query()->where('inconnu', true)->select('id'))
            ->groupBy('buts.joueur_id', 'buts.equipe_id')
            ->selectRaw('buts.joueur_id, buts.equipe_id, count(*) as buts')->orderByDesc('buts')->toBase()->get();
        $max = (int) ($lignes->first()->buts ?? 0);

        return $max > 0 ? $lignes->where('buts', $max)->values() : collect();
    }

    public static function valider(Distinction $distinction, User $admin): void
    {
        abort_unless($distinction->organisation->roleDe($admin)?->peutAdministrer() ?? false, 403);
        $distinction->forceFill(['statut' => 'validee', 'valide_par' => $admin->id, 'valide_at' => now()])->save();
    }

    public static function devalider(Distinction $distinction, User $admin): void
    {
        abort_unless($distinction->organisation->roleDe($admin)?->peutAdministrer() ?? false, 403);
        $distinction->forceFill(['statut' => 'proposee', 'valide_par' => null, 'valide_at' => null])->save();
    }

    /**
     * Équipes les plus titrées de l'organisation (repris de Mondialito Sports) : titres de champion validés des
     * tournois terminés, regroupés par nom d'équipe.
     *
     * @return Collection<int, array{nom: string, titres: int}>
     */
    public static function equipesTitrees(): Collection
    {
        return Distinction::query()->validees()->where('type', 'champion')->whereHas('tournoi', fn ($query) => $query->where('statut', StatutTournoi::Termine))
            ->with('equipe')->get()->filter(fn (Distinction $distinction): bool => $distinction->equipe !== null)
            ->groupBy(fn (Distinction $distinction): string => Effectif::normaliser($distinction->equipe->nom))
            ->map(fn (Collection $titres): array => ['nom' => $titres->first()->equipe->nom, 'titres' => $titres->count()])
            ->sortByDesc('titres')->values();
    }

    /**
     * Chiffres d'une édition (matchs terminés seulement).
     *
     * @return array{equipes: int, matchs: int, buts: int, moyenne: float|null}
     */
    public static function chiffres(Tournoi $tournoi): array
    {
        $matchs = $tournoi->rencontres()->where('statut', StatutRencontre::Termine);
        $joues = (clone $matchs)->count();
        $buts = (int) (clone $matchs)->sum(DB::raw('coalesce(score_domicile, 0) + coalesce(score_exterieur, 0)'));

        return [
            'equipes' => Equipe::query()->where('tournoi_id', $tournoi->id)->where('statut', StatutEquipe::Inscrite)->count(),
            'matchs' => $joues,
            'buts' => $buts,
            'moyenne' => $joues ? round($buts / $joues, 1) : null,
        ];
    }
}
