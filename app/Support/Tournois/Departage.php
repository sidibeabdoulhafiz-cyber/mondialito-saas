<?php

namespace App\Support\Tournois;

use App\Models\Tournoi;

/**
 * Classe des équipes selon une liste ordonnée de critères et explique chaque place (repris de Mondialito Sports :
 * Competition\Departage). Si deux équipes restent à égalité après un critère, le suivant est examiné.
 * « Confrontation directe » se calcule sur les seuls matchs entre les équipes encore à égalité.
 * « Tirage au sort » utilise un ordre tiré une seule fois par le serveur et conservé (tournois.ordre_tirage).
 */
final class Departage
{
    /** @var array<string, string> « a-b » => raison pour laquelle a est devant b */
    private array $raisons = [];

    public function __construct(private Tournoi $tournoi, private Statistiques $stats) {}

    /**
     * @param  list<int>  $ids
     * @param  list<string>  $criteres  dans l'ordre de priorité (après les points, si $parPoints)
     * @return array{ordre: list<int>, raisons: array<string, string>, egalites: array<int, int>}
     */
    public function classer(array $ids, array $criteres, bool $parPoints = false): array
    {
        $this->raisons = [];
        $ordre = $this->trier(array_values(array_map('intval', $ids)), $parPoints ? ['points', ...$criteres] : $criteres);
        $egalites = [];

        foreach ($ordre as $i => $id) {
            $suivant = $ordre[$i + 1] ?? null;

            if ($suivant !== null && ! isset($this->raisons[$id.'-'.$suivant])) {
                $egalites[$id] = $suivant;
            }
        }

        return ['ordre' => $ordre, 'raisons' => $this->raisons, 'egalites' => $egalites];
    }

    /**
     * @param  list<int>  $ids
     * @param  list<string>  $criteres
     * @return list<int>
     */
    private function trier(array $ids, array $criteres): array
    {
        if (count($ids) <= 1 || $criteres === []) {
            return $ids;
        }

        $critere = array_shift($criteres);
        $valeurs = $this->valeurs($ids, $critere);
        $sens = $critere === 'points' ? 'haut' : (Criteres::LISTE[$critere][2] ?? 'haut');

        $groupes = [];
        foreach ($ids as $id) {
            $groupes[(string) $valeurs[$id]][] = $id;
        }

        uksort($groupes, fn ($a, $b): int => $sens === 'haut' ? ((float) $b <=> (float) $a) : ((float) $a <=> (float) $b));

        $ordre = [];
        foreach (array_values($groupes) as $k => $groupe) {
            $trie = $this->trier($groupe, $criteres);

            if ($k > 0) {
                $precedent = end($ordre);
                $this->raisons[$precedent.'-'.$trie[0]] = $this->texte($critere, $valeurs[$precedent], $valeurs[$trie[0]]);
            }

            $ordre = [...$ordre, ...$trie];
        }

        return $ordre;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function valeurs(array $ids, string $critere): array
    {
        $valeurs = [];

        if ($critere === 'confrontation_directe') {
            $mini = new Statistiques($this->stats->entre($ids), $ids);

            foreach ($ids as $id) {
                $valeurs[$id] = $mini->valeur($id, 'points') * 1000 + $mini->valeur($id, 'difference_buts');
            }

            return $valeurs;
        }

        if ($critere === 'tirage_au_sort') {
            $ordre = $this->ordreTirage($ids);

            foreach ($ids as $id) {
                $valeurs[$id] = -$ordre[$id];   // n° 1 tiré = le mieux placé
            }

            return $valeurs;
        }

        foreach ($ids as $id) {
            $valeurs[$id] = $this->stats->valeur($id, $critere);
        }

        return $valeurs;
    }

    private function texte(string $critere, int $a, int $b): string
    {
        return match ($critere) {
            'points' => 'plus de points ('.$a.' contre '.$b.')',
            'difference_buts' => 'meilleure différence de buts ('.sprintf('%+d', $a).' contre '.sprintf('%+d', $b).')',
            'buts_marques' => 'meilleure attaque ('.$a.' buts marqués contre '.$b.')',
            'buts_encaisses' => 'meilleure défense ('.$a.' buts encaissés contre '.$b.')',
            'fair_play' => 'meilleur fair-play ('.$a.' point'.($a > 1 ? 's' : '').' de pénalité contre '.$b.')',
            'cartons_jaunes' => 'moins de cartons jaunes ('.$a.' contre '.$b.')',
            'victoires' => 'plus de victoires ('.$a.' contre '.$b.')',
            'confrontation_directe' => 'confrontation directe',
            'tirage_au_sort' => 'tirage au sort (n° '.(-$a).' contre n° '.(-$b).')',
            default => Criteres::libelle($critere),
        };
    }

    /**
     * Ordre tiré au sort une fois par le serveur et conservé : une équipe sans numéro en reçoit un, à la suite.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function ordreTirage(array $ids): array
    {
        $ordre = array_map('intval', (array) ($this->tournoi->fresh()?->ordre_tirage ?? []));
        $manquants = array_values(array_diff($ids, array_map('intval', array_keys($ordre))));

        if ($manquants !== []) {
            $numero = $ordre ? max($ordre) : 0;

            foreach (Poules::melanger($manquants) as $id) {
                $ordre[$id] = ++$numero;
            }

            $this->tournoi->forceFill(['ordre_tirage' => $ordre])->saveQuietly();
        }

        return $ordre;
    }
}
