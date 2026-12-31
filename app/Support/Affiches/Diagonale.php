<?php

namespace App\Support\Affiches;

use App\Models\Equipe;
use App\Models\Rencontre;
use App\Support\Gd;

/**
 * « Diagonale » : deux camps séparés par un trait de couleur en biais ; les bandes et le titre penchent dans le même sens.
 */
final class Diagonale extends Composition
{
    /** Pente du trait : ce qu'il monte de gauche à droite. */
    private const PENTE = 200;

    protected function estClaire(): bool
    {
        return false;
    }

    protected function fondPropre(): void
    {
        $this->hachures(0, $this->h, $this->palette->motif, 0.1);

        if ($this->affiche->type->estUneListe()) {
            $this->forme([[0, 0], [430, 0], [0, 380]], $this->palette->accent, 0.16);
            $this->forme([[self::L, $this->h], [self::L - 560, $this->h], [self::L, $this->h - 430]], $this->palette->accent, 0.16);
        }
    }

    /**
     * Rectangle penché ; $x et $l se mesurent au milieu de sa hauteur.
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private function penche(float $x, float $y, float $l, float $h, array $rgb, float $opacite = 1): void
    {
        $b = min(26, $h * 0.16);
        $this->forme([[$x + $b, $y], [$x + $l + $b, $y], [$x + $l - $b, $y + $h], [$x - $b, $y + $h]], $rgb, $opacite);
    }

    /**
     * Le camp du bas, sous le trait qui passe par $milieu au centre.
     */
    private function trait(float $milieu): void
    {
        [$g, $d] = [$milieu + self::PENTE / 2, $milieu - self::PENTE / 2];
        $this->forme([[0, $g], [self::L, $d], [self::L, $this->h], [0, $this->h]], $this->palette->sombre);
        $this->forme([[0, $g], [self::L, $d], [self::L, $d + 20], [0, $g + 20]], $this->palette->accent);
    }

    protected function vedette(): void
    {
        $p = $this->palette;
        $photos = $this->photos();
        $camps = $this->camps();
        // Le pied se redessine à la fin : on ne garde ici que sa hauteur.
        $bas = $this->pied();

        if ($photos) {
            $this->avecPhotos($photos, $camps, $bas);

            return;
        }

        $textes = [[$this->moment(), $camps ? 38 : 46, 800, $p->accent, 4, $this->champion() ? 1 : 2], [$this->lieu(), $camps ? 27 : 32, 700, Gd::BLANC, 8, $this->champion() ? 1 : 2], [$this->tirsAuBut(), 24, 700, Gd::BLANC, 8, 1], [$this->message(), 25, 500, Gd::BLANC, 10, 3], [$this->affiche->places, 25, 800, $p->accent, 0, 2]];

        if (! $camps) {
            $champion = $this->champion();
            $milieu = $this->haut + ($bas - $this->haut) * 0.62;
            $this->trait($milieu);
            $this->pied();
            $haut = $this->enseigne(self::MARGE, $this->haut, 104, self::L - self::MARGE, Gd::BLANC);
            // Le titre s'arrête avant le trait, plus haut à droite qu'à gauche.
            $this->grandTitre(Gd::BLANC, $p->accent, self::MARGE, 'g', 900, $haut + 30, $milieu - self::PENTE / 2 - ($champion ? -10 : 6), 200, 0.5);

            if ($champion) {
                $d = min(270, ($bas - $milieu) * 0.8);
                $cy = ($milieu + $bas) / 2 - 20;
                $this->logoEquipe($champion, self::L - self::MARGE - $d / 2, $cy, $d);
                $textes = [[$this->nomEnVedette(), 56, 800, Gd::BLANC, 10, 3], ...$textes];
                $this->pile($textes, self::MARGE, 'g', 900 - $d - 40, $milieu + self::PENTE / 2 + 24, $bas);

                return;
            }

            $this->pile($textes, self::L - self::MARGE, 'd', 780, $milieu + 60, $bas, 0.6);

            return;
        }

        $infos = $this->carree() ? 150 : 210;
        $carree = $this->carree();
        $haut = $this->haut + ($carree ? 160 : 230);
        $fin = $bas - $infos;
        $milieu = ($haut + $fin) / 2;
        $this->trait($milieu);
        $this->pied();
        $this->enseigne(self::MARGE, $this->haut, $carree ? 74 : 100, 640, Gd::BLANC);
        $this->grandTitre(Gd::BLANC, $p->accent, self::MARGE, 'g', $carree ? 620 : 900, $this->haut + ($carree ? 84 : 112), $haut + 8, 96, 0, true);

        if ($phase = $this->phase()) {
            $this->pastille($phase, 19, self::L - self::MARGE, $this->haut + 6, $p->accent, $p->sur($p->accent), 'd', largeurMax: 300);
        }

        $d = min(230, ($fin - $haut) * 0.42);
        $taille = min(56, $d * 0.27);

        foreach ($camps as $i => [$equipe, $nom, $score]) {
            $premier = $i === 0;
            $cy = $premier ? $haut + ($carree ? 0.27 : 0.26) * ($fin - $haut) : $haut + ($carree ? 0.77 : 0.76) * ($fin - $haut);
            $x = $premier ? self::MARGE : self::L - self::MARGE;
            $sens = $premier ? 1 : -1;
            $this->logoEquipe($equipe, $x + $sens * $d / 2, $cy, $d);
            $x += $sens * ($d + 32);
            $place = 900 - $d - 32 - ($score === null ? 0 : 170);
            $this->pile([[$nom, $taille, 800, Gd::BLANC, 0, 3]], $x, $premier ? 'g' : 'd', $place, $cy - $d / 2, $cy + $d / 2);

            if ($score !== null) {
                $chiffre = min(140, $d * 0.68);
                $this->ligne($score, $chiffre, 30, 800, $p->accent, $premier ? self::L - self::MARGE : self::MARGE, $cy + $chiffre * 0.47, 160, $premier ? 'd' : 'g');
            }
        }

        if ($camps[0][2] === null) {
            $rayon = min(66, $d * 0.32);
            imagefilledellipse($this->im, $this->u(self::L / 2), $this->u($milieu + 10), $this->u($rayon * 2), $this->u($rayon * 2), Gd::c($this->im, $p->accent));
            $this->texte('VS', $rayon * 0.68, 800, $p->sur($p->accent), self::L / 2, $milieu + 10 + $rayon * 0.32, 'c');
        }

        $this->pile($textes, self::MARGE, 'g', 900, $fin + 16, $bas);
    }

    /**
     * La photo occupe le camp du haut ; deux joueurs se partagent ce camp.
     *
     * @param  list<\GdImage>  $photos
     * @param  list<array{0: ?Equipe, 1: string, 2: ?string}>  $camps
     */
    private function avecPhotos(array $photos, array $camps, float $bas): void
    {
        $p = $this->palette;
        $milieu = $this->haut + ($bas - $this->haut) * 0.55;
        $h = $milieu + self::PENTE / 2;

        if (count($photos) === 1) {
            $this->fondre($photos[0], 400, 680, $h, 250, 0);
        } else {
            $this->fondre($photos[0], 0, 600, $h, 0, 110);
            $this->fondre($photos[1], 480, 600, $h, 110, 0);
        }

        $this->voile(0, 260, $p->sombre, 0.75, 0);
        $this->trait($milieu);
        $this->pied();
        $this->enseigne(self::MARGE, $this->haut, 96, 660, Gd::BLANC);

        if ($phase = $this->phase()) {
            $this->pastille($phase, 19, self::L - self::MARGE, $this->haut + 6, $p->accent, $p->sur($p->accent), 'd', largeurMax: 300);
        }

        $y = $milieu + self::PENTE / 2 + 6;
        $champion = $this->champion();
        $reste = $bas - $y;
        // À droite, le trait est plus haut : le titre y prend sa place, aligné à droite.
        $y = $this->grandTitre(Gd::BLANC, $p->accent, self::L - self::MARGE, 'd', $camps ? 640 : 760, $milieu + 34, $y + $reste * ($camps ? 0.16 : 0.34), 96, 1, (bool) $camps) + 18;

        if ($camps) {
            $rang = min(74, ($bas - $y) * 0.26);

            foreach ($camps as [$equipe, $nom, $score]) {
                $this->penche(self::MARGE + 12, $y, 876, $rang * 0.9, $p->barre);
                $this->logoEquipe($equipe, self::MARGE + 24 + $rang * 0.45, $y + $rang * 0.45, $rang * 0.74);
                $taille = min(32, $rang * 0.42);
                $this->ligne($nom, $taille, 14, 800, $p->encreBarre, self::MARGE + 48 + $rang * 0.85, $y + $rang * 0.45 + $taille * 0.47, 620);
                $score === null ? null : $this->texte($score, $taille * 1.3, 800, $p->encreBarre, self::L - self::MARGE - 30, $y + $rang * 0.45 + $taille * 0.62, 'd');
                $y += $rang;
            }
        }

        $this->pile([[$champion ? $this->nomEnVedette() : null, 50, 800, Gd::BLANC, 6, 2], [$this->moment(), 34, 800, $p->accent, 4, 1], [$this->lieu(), 25, 700, Gd::BLANC, 6, 1], [$this->tirsAuBut(), 23, 700, Gd::BLANC, 6, 1],
            [$this->message(), 24, 500, Gd::BLANC, 8, 2], [$this->affiche->places, 24, 800, $p->accent, 0, 2]], $camps ? self::MARGE : self::L - self::MARGE, $camps ? 'g' : 'd', 900, $y + 6, $bas);
    }

    protected function cadre(float $bas): array
    {
        [$titre, $sousTitre] = $this->titres();
        $p = $this->palette;
        $carree = $this->carree();
        $y = $this->enseigne(self::MARGE, $this->haut, $carree ? 74 : 100, self::L - self::MARGE, Gd::BLANC) + ($carree ? 14 : 26);
        $h = $carree ? 84 : 120;
        $texte = mb_strtoupper($titre);
        $taille = Gd::ajuster($texte, $this->u(800), $this->u($carree ? 54 : 80), $this->u(30), 800) * self::L / imagesx($this->im);
        $l = Gd::largeur($texte, $this->u($taille), 800) * self::L / imagesx($this->im);
        // L'aplat part du bord de l'affiche ; le texte reste à la marge.
        $this->forme([[0, $y], [self::MARGE + $l + 74, $y], [self::MARGE + $l + 34, $y + $h], [0, $y + $h]], $p->accent);
        $this->texte($texte, $taille, 800, $p->sur($p->accent), self::MARGE, $y + $h / 2 + $taille * 0.47);
        $y += $h;

        if ($sousTitre) {
            $this->ligne($sousTitre, $carree ? 23 : 28, 15, 700, Gd::BLANC, self::MARGE, $y + ($carree ? 36 : 46), 900);
            $y += $carree ? 42 : 54;
        }

        return [$y + 28, $bas];
    }

    /**
     * Deux parallélogrammes dos à dos, un par camp ; le score entre les deux.
     */
    protected function bandeMatch(Rencontre $rencontre, float $y, float $pas): void
    {
        $p = $this->palette;
        $precision = $this->precision($rencontre);
        $h = $pas * 0.6;
        $haut = $y + $pas * 0.27;
        $cy = $haut + $h / 2;
        $demi = $rencontre->score() === null ? 46 : 62;
        $l = ($this->d - $this->g) / 2 - $demi - 20;
        $place = $l - $h * 0.8 - 58;
        $taille = $this->tailleDesNoms($rencontre, min(27, $h * 0.38), $place);

        if ($precision !== '') {
            $this->ligne($precision, $pas * 0.15, 11, 800, $p->accent, $this->g + 10, $haut - 9, 800);
        }

        $clair = [$p->barre, $p->encreBarre];
        $vif = [$p->accent, $p->sur($p->accent)];

        foreach ($this->duel($rencontre) as $i => [$equipe, $nom, $score, $perdu]) {
            $x = $i === 0 ? $this->g + 14 : $this->d - 14 - $l;
            // Une fois joué, la couleur va au vainqueur.
            [$fond, $encre] = $score === null ? ($i === 0 ? $clair : $vif) : ($rencontre->vainqueurId() !== null && ! $perdu ? $vif : $clair);
            $this->penche($x, $haut, $l, $h, $fond);
            $sens = $i === 0 ? 1 : -1;
            $bord = $i === 0 ? $x + 20 : $x + $l - 20;
            $this->logoEquipe($equipe, $bord + $sens * $h * 0.4, $cy, $h * 0.78);
            $this->ligne($nom, $taille, 12, 800, $encre, $bord + $sens * ($h * 0.8 + 16), $cy + $taille * 0.47, $place, $i === 0 ? 'g' : 'd');
        }

        $centre = $rencontre->score() === null ? 'VS' : $rencontre->score_domicile.' – '.$rencontre->score_exterieur;
        $grand = min(38, $h * 0.5);
        $this->ligne($centre, $grand, 14, 800, Gd::BLANC, self::L / 2, $cy + $grand * 0.47, $demi * 2 - 8, 'c');
    }

    protected function fondDeLigne(float $x, float $y, float $l, float $h, int $rang): void
    {
        // Une case étroite garde toute sa largeur pour le nom.
        $retrait = $l < 400 ? 4 : 12;
        $this->penche($x + $retrait, $y, $l - 2 * $retrait, $h, $this->palette->barre);
    }

    protected function caseLogo(float $x, float $y, float $cote): void
    {
        $this->penche($x + 12, $y, $cote - 12, $cote, $this->palette->accent);
    }

    protected function casePoints(float $x, float $y, float $l, float $h): void
    {
        $this->penche($x + 10, $y, $l - 22, $h, $this->palette->accent);
    }
}
