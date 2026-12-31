<?php

namespace App\Support\Affiches;

use App\Models\Equipe;
use App\Models\Rencontre;
use App\Support\Gd;

/**
 * « Stade » : soir de match, projecteurs allumés, pelouse au premier plan et textes sur l'écran géant.
 */
final class Stade extends Composition
{
    protected float $g = 118;

    protected float $d = 962;

    protected function estClaire(): bool
    {
        return false;
    }

    protected function fondPropre(): void
    {
        $p = $this->palette;
        $h = $this->h;
        $nuit = Gd::melange($p->sombre, [2, 4, 12], 0.35);

        for ($y = 0; $y < $h; $y += 2) {
            $this->rect(0, $y, self::L, 2, Gd::melange($nuit, $p->fond, min(1, max(0, $y / $h - 0.1) * 1.25)));
        }

        // Tribunes : rangs de points clairs, plus serrés au loin.
        mt_srand(11);

        for ($y = $h * 0.5; $y < $h * 0.74; $y += 13) {
            for ($x = mt_rand(0, 14); $x < self::L; $x += mt_rand(13, 22)) {
                $this->rect($x, $y + mt_rand(0, 5), 5, 5, mt_rand(0, 5) ? $p->motif : Gd::BLANC, 0, mt_rand(12, 34) / 100);
            }
        }

        mt_srand();
        $this->pelouse($h * 0.75);

        foreach ([[70, 1], [self::L - 70, -1]] as [$x, $sens]) {
            // Faisceaux : plusieurs triangles légers se superposent.
            foreach ([[330, 760], [420, 690], [520, 620]] as [$de, $a]) {
                $this->forme([[$x, 50], [$x + $sens * $de - $sens * 170, $h * 0.86], [$x + $sens * $a, $h * 0.86]], Gd::BLANC, 0.045);
            }

            foreach ([[-1, 0], [0, 0], [1, 0], [-1, 1], [0, 1], [1, 1]] as [$i, $j]) {
                foreach ([44, 32, 22] as $rang => $diametre) {
                    imagefilledellipse($this->im, $this->u($x + $i * 34), $this->u(34 + $j * 34), $this->u($diametre), $this->u($diametre), Gd::c($this->im, Gd::BLANC, [0.1, 0.25, 0.95][$rang]));
                }
            }
        }
    }

    /**
     * Terrain vu de la touche, en perspective, dans la couleur de l'organisateur.
     */
    private function pelouse(float $haut): void
    {
        $p = $this->palette;
        $cx = self::L / 2;
        $bas = $this->h;
        $this->forme([[0, $haut], [self::L, $haut], [self::L, $bas], [0, $bas]], Gd::melange($p->fond, $p->sombre, 0.35));

        for ($i = -5; $i < 5; $i += 2) {
            $this->forme([[$cx + $i * 130, $haut], [$cx + ($i + 1) * 130, $haut], [$cx + ($i + 1) * 300, $bas], [$cx + $i * 300, $bas]], $p->motif, 0.14);
        }

        $trait = Gd::c($this->im, Gd::BLANC, 0.13);
        imagesetthickness($this->im, $this->u(4));
        imageline($this->im, 0, $this->u($haut), imagesx($this->im), $this->u($haut), $trait);
        imageline($this->im, $this->u($cx), $this->u($haut), $this->u($cx), imagesy($this->im), $trait);
        imagearc($this->im, $this->u($cx), $this->u(($haut + $bas) / 2), $this->u(620), $this->u(($bas - $haut) * 0.62), 0, 360, $trait);
        imagesetthickness($this->im, 1);
    }

    /**
     * Écran géant : cadre foncé, filet lumineux, deux câbles jusqu'en haut de l'affiche.
     */
    private function ecran(float $x, float $y, float $l, float $h, bool $cables = false): void
    {
        $p = $this->palette;

        if ($cables) {
            foreach ([$x + 90, $x + $l - 94] as $cable) {
                $this->rect($cable, 0, 5, $y, Gd::BLANC, 0, 0.35);
            }
        }

        $this->rect($x - 5, $y - 5, $l + 10, $h + 10, $p->accent, 26);
        $this->rect($x, $y, $l, $h, Gd::melange($p->sombre, [3, 5, 12], 0.5), 22);
    }

    protected function vedette(): void
    {
        $p = $this->palette;
        $photos = $this->photos();
        $camps = $this->camps();
        $champion = $this->champion();
        $carree = $this->carree();

        if (count($photos) === 1) {
            $this->joueurAuCentre($photos[0], $camps || $champion);
        } elseif ($photos) {
            $this->fondre($photos[0], 0, 600, $this->h * 0.7, 0, 130);
            $this->fondre($photos[1], 480, 600, $this->h * 0.7, 130, 0);
            $this->bas(0.7, 1);
        }

        $bas = $this->pied();
        $textes = [[$this->moment(), $camps ? 38 : 46, 800, $p->accent, 4, 1], [$this->lieu(), 27, 700, Gd::BLANC, 6, 2], [$this->message(), 25, 500, Gd::BLANC, 8, 3], [$this->affiche->places, 25, 800, $p->accent, 0, 2]];
        $infos = min(($bas - $this->haut) * 0.24, 34 + 58 * count(array_filter($textes, fn (array $texte): bool => filled($texte[0]))));

        if ($photos) {
            $this->voile(0, 250, $p->sombre, 0.85, 0);
            $this->logo(self::L / 2, $this->haut, 104, 'c');
            $ecran = $camps ? min(250, ($bas - $this->haut) * 0.24) : ($champion ? 150 : 0);
            $haut = $bas - $infos - $ecran - 10;
            $this->grandTitre(Gd::BLANC, $p->accent, self::L / 2, 'c', 900, $haut - ($camps || $champion ? 130 : 260), $haut - 14, $camps || $champion ? 88 : 130, 1, $camps || $champion);

            if ($camps) {
                $this->ecran(self::MARGE, $haut, 900, $ecran);
                $this->tableauDAffichage($camps, $haut, $ecran);
            } elseif ($champion) {
                $this->pile([[$this->nomEnVedette(), 56, 800, Gd::BLANC, 0, 2]], self::L / 2, 'c', 900, $haut, $haut + $ecran);
            }

            $this->pile($textes, self::L / 2, 'c', 900, $bas - $infos + 6, $bas);

            return;
        }

        $largeur = $this->logo(self::L / 2, $this->haut, $carree ? 84 : 112, 'c');
        $y = $this->haut + ($largeur ? ($carree ? 84 : 112) + 40 : 26);
        $this->ligne($this->signature(), 26, 16, 700, Gd::BLANC, self::L / 2, $y, 700, 'c');
        $y += 18;
        $dispo = $bas - $infos - $y;
        $ecran = $camps ? $dispo * 0.62 : ($champion ? $dispo * 0.58 : 0);

        if ($camps || $champion) {
            $this->grandTitre(Gd::BLANC, $p->accent, self::L / 2, 'c', 860, $y, $y + $dispo - $ecran - 26, 124, 0.5, $carree);
            $haut = $y + $dispo - $ecran - 8;
            $this->ecran(self::MARGE, $haut, 900, $ecran);

            if ($champion) {
                $d = $ecran * 0.6;
                $this->halo(self::L / 2, $haut + $d / 2 + 24, $d);
                $this->logoEquipe($champion, self::L / 2, $haut + $d / 2 + 24, $d);
                $this->pile([[$this->nomEnVedette(), 50, 800, Gd::BLANC, 0, 2]], self::L / 2, 'c', 820, $haut + $d + 32, $haut + $ecran - 14);
            } else {
                $this->tableauDAffichage($camps, $haut, $ecran);
            }
        } else {
            // Sans équipes, l'écran porte le titre.
            $this->ecran(self::MARGE, $y + 14, 900, $dispo - 26);
            $this->grandTitre(Gd::BLANC, $p->accent, self::L / 2, 'c', 800, $y + 40, $y + $dispo - 38, 190, 0.5);
        }

        $this->pile($textes, self::L / 2, 'c', 900, $bas - $infos + 8, $bas);
    }

    private function joueurAuCentre(\GdImage $photo, bool $match): void
    {
        $h = $this->h * ($match ? 0.6 : 0.7);

        if (PhotoAffiche::estDetouree($photo)) {
            $this->lumiere(self::L / 2, $this->h * 0.36, 480);
            $ratio = min(($h - $this->haut - 60) / imagesy($photo), 860 / imagesx($photo));
            [$nl, $nh] = [imagesx($photo) * $ratio, imagesy($photo) * $ratio];
            imagecopyresampled($this->im, $photo, $this->u((self::L - $nl) / 2), $this->u($h - $nh), 0, 0, $this->u($nl), $this->u($nh), imagesx($photo), imagesy($photo));
        } else {
            $this->fondre($photo, 90, 900, $h, 200, 200);
        }

        $this->bas($match ? 0.74 : 0.6, 1);
    }

    private function halo(float $x, float $y, float $d): void
    {
        for ($r = $d * 1.22; $r > $d; $r -= 8) {
            imagefilledellipse($this->im, $this->u($x), $this->u($y), $this->u($r), $this->u($r), Gd::c($this->im, $this->palette->accent, 0.05));
        }
    }

    /**
     * Les deux écussons et le score, comme sur le panneau du stade.
     *
     * @param  list<array{0: ?Equipe, 1: string, 2: ?string}>  $camps
     */
    private function tableauDAffichage(array $camps, float $haut, float $h): void
    {
        $p = $this->palette;
        $grand = $h > 260;
        $tete = $grand ? 58 : 38;
        $this->ligne((string) $this->phase(), $grand ? 22 : 17, 12, 800, $p->accent, self::L / 2, $haut + $tete - 8, 700, 'c');
        $noms = min(88, $h * 0.27);
        $joue = $camps[0][2] !== null;
        $d = min($joue ? 250 : 290, $h - $tete - $noms - 22);
        // L'ensemble se place au milieu de l'écran.
        $cy = $haut + $tete + 8 + $d / 2 + max(0, $h - $tete - $noms - 22 - $d) / 2;

        foreach ($camps as $i => [$equipe, $nom]) {
            $x = $i === 0 ? 285 : self::L - 285;
            $this->logoEquipe($equipe, $x, $cy, $d);
            $this->pile([[$nom, min(30, $noms * 0.36), 800, Gd::BLANC, 0, 2]], $x, 'c', 360, $cy + $d / 2 + 8, $cy + $d / 2 + 8 + $noms, 0.1);
        }

        if (! $joue) {
            $taille = min(64, $d * 0.34);
            $this->texte('VS', $taille, 800, $p->accent, self::L / 2, $cy + $taille * 0.47, 'c');

            return;
        }

        $taille = min(110, $d * 0.56);
        $this->ligne($camps[0][2].' – '.$camps[1][2], $taille, 24, 800, $p->accent, self::L / 2, $cy + $taille * 0.47, 510 - $d - 50, 'c');
        $tirs = $this->tirsAuBut();
        $tirs ? $this->ligne($tirs, 20, 12, 700, Gd::BLANC, self::L / 2, $cy + $taille * 0.47 + 40, 510 - $d - 10, 'c') : null;
    }

    protected function cadre(float $bas): array
    {
        [$titre, $sousTitre] = $this->titres();
        $carree = $this->carree();
        $haut = $this->haut - 10;
        $tete = $carree ? 156 : 236;
        $this->ecran(self::MARGE - 6, $haut, 912, $bas - $haut - 6, cables: true);
        $largeur = $this->logo($this->g, $haut + 24, $carree ? 74 : 104);
        $x = $this->g + ($largeur ? $largeur + 28 : 0);
        $this->pile([[$this->signature(), $carree ? 20 : 24, 700, Gd::BLANC, 10, 1], [mb_strtoupper($titre), $carree ? 54 : 76, 800, $this->palette->accent, 0, 1], [$sousTitre, $carree ? 21 : 26, 700, Gd::BLANC, 0, 1]], $x, 'g', $this->d - $x, $haut + 18, $haut + $tete);
        $this->rect($this->g, $haut + $tete + 12, $this->d - $this->g, 3, $this->palette->accent, 0, 0.7);

        return [$haut + $tete + 36, $bas - 30];
    }

    /**
     * Ligne d'écran : écusson et nom de chaque côté, chiffres lumineux au centre.
     */
    protected function bandeMatch(Rencontre $rencontre, float $y, float $pas): void
    {
        $p = $this->palette;
        $precision = $this->precision($rencontre);
        $h = $pas - 12;
        $this->fondDeLigne($this->g, $y, $this->d - $this->g, $h, 0);
        $etage = $precision === '' ? 0 : $h * 0.27;
        $cy = $y + $etage + ($h - $etage) / 2;
        $d = min(78, ($h - $etage) * 0.84);
        $demi = $rencontre->score() === null ? 44 : 66;
        $place = ($this->d - $this->g) / 2 - $demi - $d - 40;
        $taille = $this->tailleDesNoms($rencontre, min(27, $d * 0.42), $place);

        if ($precision !== '') {
            $this->ligne($precision, min(18, $etage * 0.62), 10, 700, $p->accent, self::L / 2, $y + $etage * 0.92, 700, 'c');
        }

        foreach ($this->duel($rencontre) as $i => [$equipe, $nom, , $perdu]) {
            $sens = $i === 0 ? 1 : -1;
            $bord = ($i === 0 ? $this->g : $this->d) + $sens * 16;
            $this->logoEquipe($equipe, $bord + $sens * $d / 2, $cy, $d);
            $this->ligne($nom, $taille, 12, 800, Gd::BLANC, $bord + $sens * ($d + 16), $cy + $taille * 0.47, $place, $i === 0 ? 'g' : 'd', $perdu ? 0.5 : 1);
        }

        $centre = $rencontre->score() === null ? 'VS' : $rencontre->score_domicile.' – '.$rencontre->score_exterieur;
        $grand = min(46, $d * 0.62);
        $this->ligne($centre, $grand, 14, 800, $p->accent, self::L / 2, $cy + $grand * 0.47, $demi * 2 - 8, 'c');
    }

    protected function fondDeLigne(float $x, float $y, float $l, float $h, int $rang): void
    {
        $this->rect($x, $y, $l, $h, Gd::melange(Gd::melange($this->palette->sombre, [3, 5, 12], 0.5), $this->palette->motif, 0.3), 12);
    }

    protected function caseLogo(float $x, float $y, float $cote): void {}

    protected function encreDeLigne(): array
    {
        return Gd::BLANC;
    }
}
