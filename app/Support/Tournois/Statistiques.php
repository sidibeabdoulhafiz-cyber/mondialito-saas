<?php

namespace App\Support\Tournois;

use App\Enums\TypeCarton;
use App\Models\Carton;
use App\Models\Rencontre;
use Illuminate\Support\Collection;

/**
 * Statistiques des équipes sur un ensemble de matchs (repris de Mondialito Sports : Competition\Statistiques).
 * Victoire 3 points, nul 1, défaite 0 ; double forfait : les deux perdent, sauf vainqueur désigné.
 * Cartons de la feuille de match (annulés exclus) ; fair-play selon le barème du tournoi.
 */
final class Statistiques
{
    /** @var array<int, array<string, int>> */
    public array $equipes = [];

    /**
     * @param  Collection<int, Rencontre>  $rencontres  matchs en cours ou terminés, avec un score
     * @param  list<int>  $ids
     */
    public function __construct(public Collection $rencontres, array $ids)
    {
        foreach ($ids as $id) {
            $this->equipes[$id] = ['joues' => 0, 'victoires' => 0, 'nuls' => 0, 'defaites' => 0, 'points' => 0,
                'buts_marques' => 0, 'buts_encaisses' => 0, 'difference_buts' => 0,
                'cartons_jaunes' => 0, 'cartons_rouges' => 0, 'fair_play' => 0];
        }

        foreach ($rencontres as $rencontre) {
            $domicile = (int) $rencontre->equipe_domicile_id;
            $exterieur = (int) $rencontre->equipe_exterieur_id;

            if (! isset($this->equipes[$domicile], $this->equipes[$exterieur]) || $rencontre->score() === null) {
                continue;
            }

            foreach ([[$domicile, $rencontre->score_domicile, $rencontre->score_exterieur], [$exterieur, $rencontre->score_exterieur, $rencontre->score_domicile]] as [$id, $pour, $contre]) {
                $stats = &$this->equipes[$id];
                $stats['joues']++;
                $stats['buts_marques'] += $pour;
                $stats['buts_encaisses'] += $contre;

                if ($rencontre->forfait === 'double') {
                    $gagne = (int) $rencontre->forfait_vainqueur_id === $id;
                    $stats[$gagne ? 'victoires' : 'defaites']++;
                    $stats['points'] += $gagne ? 3 : 0;
                } elseif ($pour === $contre) {
                    $stats['nuls']++;
                    $stats['points'] += 1;
                } else {
                    $stats[$pour > $contre ? 'victoires' : 'defaites']++;
                    $stats['points'] += $pour > $contre ? 3 : 0;
                }

                unset($stats);
            }
        }

        foreach ($this->equipes as $id => $stats) {
            $this->equipes[$id]['difference_buts'] = $stats['buts_marques'] - $stats['buts_encaisses'];
        }

        $this->compterLesCartons();
    }

    private function compterLesCartons(): void
    {
        $premier = $this->rencontres->first();

        if (! $premier || $this->equipes === []) {
            return;
        }

        $bareme = Regles::bareme($premier->tournoi);
        $cartons = Carton::query()
            ->whereIn('rencontre_id', $this->rencontres->pluck('id'))
            ->whereIn('equipe_id', array_keys($this->equipes))
            ->get(['equipe_id', 'type']);

        foreach ($cartons as $carton) {
            $id = (int) $carton->equipe_id;
            $this->equipes[$id][$carton->type === TypeCarton::Jaune ? 'cartons_jaunes' : 'cartons_rouges']++;
            $this->equipes[$id]['fair_play'] += $bareme[$carton->type->value] ?? 0;
        }
    }

    public function valeur(int $id, string $cle): int
    {
        return (int) ($this->equipes[$id][$cle] ?? 0);
    }

    /**
     * Matchs entre les équipes données uniquement (confrontation directe).
     *
     * @param  list<int>  $ids
     * @return Collection<int, Rencontre>
     */
    public function entre(array $ids): Collection
    {
        return $this->rencontres->filter(fn (Rencontre $rencontre): bool => in_array((int) $rencontre->equipe_domicile_id, $ids, true)
            && in_array((int) $rencontre->equipe_exterieur_id, $ids, true));
    }
}
