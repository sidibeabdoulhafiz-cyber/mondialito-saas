<?php

namespace App\Support\Affiches;

use App\Enums\TypeAffiche;

/**
 * Mise en page complète : la même main dessine les affiches en vedette (match, résultat, lancement…) et celles en liste.
 */
abstract class Composition extends DessinDeListe
{
    use Vedette;

    final protected function corps(): void
    {
        $this->affiche->type->estUneListe() ? parent::corps() : $this->vedette();
    }

    abstract protected function vedette(): void;

    /**
     * Nom en tête : celui du tournoi, ou de l'organisateur quand le tournoi est déjà le titre.
     */
    protected function signature(): string
    {
        return $this->affiche->type === TypeAffiche::Tournoi ? $this->affiche->organisation->nom : $this->affiche->tournoi->nom;
    }

    protected function carree(): bool
    {
        return $this->h < 1200;
    }

    /**
     * Logo à gauche et nom sur la même ligne. Renvoie la ligne du bas.
     *
     * @param  array{0: int, 1: int, 2: int}  $encre
     */
    protected function enseigne(float $x, float $y, float $hauteur, float $droite, array $encre): float
    {
        $largeur = $this->logo($x, $y, $hauteur);
        $gauche = $x + ($largeur ? $largeur + 22 : 0);
        $this->pile([[$this->signature(), 25, 700, $encre, 0, 2]], $gauche, 'g', $droite - $gauche, $y, $y + $hauteur);

        return $y + $hauteur;
    }

    /**
     * « SAMEDI 16 JANVIER · 16H00 ».
     */
    protected function moment(): ?string
    {
        [$quand, $heure] = $this->quandEtOu();

        return collect([$quand, $heure])->filter()->implode(' · ') ?: null;
    }

    protected function lieu(): ?string
    {
        return $this->quandEtOu()[2];
    }

    protected function phase(): ?string
    {
        return $this->affiche->rencontre ? mb_strtoupper($this->affiche->rencontre->libellePhase()) : null;
    }

    /**
     * Bandes en biais ton sur ton.
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    protected function hachures(float $haut, float $bas, array $rgb, float $opacite): void
    {
        $recul = ($bas - $haut) * 0.45;

        foreach ([[-120, 120], [260, 60], [560, 190], [900, 70], [1120, 130]] as [$x, $l]) {
            $this->forme([[$x + $recul, $haut], [$x + $recul + $l, $haut], [$x + $l, $bas], [$x, $bas]], $rgb, $opacite);
        }
    }
}
