<?php

namespace App\Support\Affiches;

use App\Enums\TypeAffiche;
use App\Models\Equipe;
use App\Models\Rencontre;
use App\Support\Gd;

/**
 * « Billet » : tout tient sur un grand ticket blanc, avec ses encoches, sa ligne à détacher et sa souche.
 */
final class Billet extends Composition
{
    private const BORD = 54;

    protected float $g = 100;

    protected float $d = 980;

    protected function estClaire(): bool
    {
        return false;
    }

    /**
     * Trame de points, comme un papier de sécurité.
     */
    protected function fondPropre(): void
    {
        $rgb = Gd::c($this->im, $this->palette->motif, 0.3);

        for ($rang = 0, $y = 14; $y < $this->h; $y += 34, $rang++) {
            for ($x = $rang % 2 ? 30 : 13; $x < self::L; $x += 34) {
                imagefilledellipse($this->im, $this->u($x), $this->u($y), $this->u(7), $this->u(7), $rgb);
            }
        }
    }

    /**
     * Ticket blanc jusqu'à $bas. Les textes prennent ensuite les couleurs du papier.
     */
    private function ticket(float $bas): float
    {
        $haut = $this->haut - 30;
        $l = self::L - 2 * self::BORD;
        // Ombre douce sous le papier.
        $this->rect(self::BORD + 6, $haut + 14, $l, $bas - $haut, $this->palette->sombre, 34, 0.35);
        $this->rect(self::BORD, $haut, $l, $bas - $haut, Gd::BLANC, 34);
        $this->palette = Palette::de($this->affiche->organisation, true);

        return $haut;
    }

    /**
     * Ligne à détacher, avec une encoche de chaque côté.
     *
     * @param  array{0: int, 1: int, 2: int}  $fond
     */
    private function detacher(float $y, array $fond): void
    {
        foreach ([self::BORD, self::L - self::BORD] as $x) {
            imagefilledellipse($this->im, $this->u($x), $this->u($y), $this->u(52), $this->u(52), Gd::c($this->im, $fond));
        }

        for ($x = self::BORD + 44; $x < self::L - self::BORD - 50; $x += 26) {
            $this->rect($x, $y - 2, 14, 4, $this->palette->encre, 0, 0.35);
        }
    }

    /**
     * Couleur du fond à cette hauteur, pour que les encoches semblent découpées.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function derriere(float $y): array
    {
        $rgb = imagecolorat($this->im, $this->u(self::BORD / 2), min(imagesy($this->im) - 1, $this->u($y)));

        return [($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255];
    }

    protected function vedette(): void
    {
        $photos = $this->photos();
        $camps = $this->camps();
        $champion = $this->champion();
        $bas = $this->pied();
        [$quand, $heure] = $this->quandEtOu();
        $cases = array_filter($this->affiche->type === TypeAffiche::HommeDuMatch ? ['Équipe' => $quand, 'Match' => $this->lieu()] : ['Date' => $quand, 'Heure' => $heure, 'Lieu' => $this->lieu()], filled(...));
        $textes = array_filter([$this->message(), $this->affiche->places], filled(...));
        $souche = $cases || $textes ? ($cases ? ($this->carree() ? 118 : 150) : 20) + count($textes) * ($this->carree() ? 42 : 52) : 0;
        $coupe = $bas - $souche;
        $fond = $this->derriere($coupe);
        $this->ticket($bas);
        $p = $this->palette;
        $y = $this->enseigne($this->g, $this->haut, $this->carree() ? 74 : 96, $this->phase() ? 660 : $this->d, $p->encre);

        if ($phase = $this->phase()) {
            $this->pastille($phase, 18, $this->d, $this->haut + 8, $p->accent, Gd::BLANC, 'd', largeurMax: 300);
        }

        $y += 24;
        $fin = $coupe - ($souche ? 40 : 30);

        if (count($photos) === 1) {
            $this->avecUnJoueur($photos[0], $camps, $y, $fin);
            $this->fermer($souche, $cases, $textes, $coupe, $bas, $fond);

            return;
        }

        if ($photos) {
            $h = ($fin - $y) * ($camps ? 0.5 : 0.62);
            $this->photosDuTicket($photos, $y, $h);
            $y += $h + 14;
        }

        $equipes = $camps ? min($photos ? 210 : 400, ($fin - $y) * ($photos ? 0.62 : 0.6)) : ($champion ? ($fin - $y) * ($photos ? 0.5 : 0.62) : 0);
        $this->grandTitre($p->encre, $p->accent, self::L / 2, 'c', $this->d - $this->g, $y, $fin - $equipes, $photos ? 84 : 172, 0.4, $photos && $camps);

        if ($camps) {
            $this->affrontement($camps, $fin - $equipes, $fin);
        } elseif ($champion) {
            $d = $equipes * 0.64;
            $this->logoEquipe($champion, self::L / 2, $fin - $equipes + $d / 2 + 8, $d);
            $this->pile([[$this->nomEnVedette(), 50, 800, $p->encre, 0, 2]], self::L / 2, 'c', 860, $fin - $equipes + $d + 14, $fin);
        }

        $this->fermer($souche, $cases, $textes, $coupe, $bas, $fond);
    }

    /**
     * @param  array<string, string>  $cases
     * @param  array<int, string>  $textes
     * @param  array{0: int, 1: int, 2: int}  $fond
     */
    private function fermer(float $souche, array $cases, array $textes, float $coupe, float $bas, array $fond): void
    {
        if ($souche > 0) {
            $this->detacher($coupe, $fond);
            $this->souche($cases, $textes, $coupe + 26, $bas - 16);
        }
    }

    /**
     * Un joueur : sa photo en hauteur à gauche, le titre et les équipes à droite.
     *
     * @param  list<array{0: ?Equipe, 1: string, 2: ?string}>  $camps
     */
    private function avecUnJoueur(\GdImage $photo, array $camps, float $haut, float $bas): void
    {
        $p = $this->palette;
        $l = $camps ? 410 : 450;
        $this->photosDuTicket([$photo], $haut, $bas - $haut, $l);
        $x = $this->g + $l + 34;
        $largeur = $this->d - $x;
        $champion = $this->champion();
        $rang = $camps ? min(130, ($bas - $haut) * 0.24) : 0;
        $fin = $bas - ($camps ? 2 * $rang + ($this->tirsAuBut() ? 40 : 0) : ($champion ? ($bas - $haut) * 0.5 : 0));
        $this->grandTitre($p->encre, $p->accent, $x, 'g', $largeur, $haut, $fin - 16, 130, $camps || $champion ? 0.4 : 0.5);

        foreach ($camps as $i => [$equipe, $nom, $score]) {
            $cy = $fin + $rang * ($i + 0.5);
            $d = $rang * 0.74;
            $this->rect($x, $fin + $rang * $i, $largeur, 2, $p->encre, 0, 0.16);
            $this->logoEquipe($equipe, $x + $d / 2, $cy, $d);
            $this->rond($x + $d / 2, $cy, $d);
            $this->pile([[$nom, 30, 800, $p->encre, 0, 2]], $x + $d + 16, 'g', $largeur - $d - 16 - ($score === null ? 0 : 74), $cy - $rang / 2 + 6, $cy + $rang / 2 - 4);
            $score === null ? null : $this->ligne($score, 58, 24, 800, $p->accent, $this->d, $cy + 27, 70, 'd');
        }

        if ($tirs = $this->tirsAuBut()) {
            $this->ligne($tirs, 21, 12, 700, $p->encre, $x, $bas - 8, $largeur);
        }

        if ($champion) {
            $d = min(230, ($bas - $fin) * 0.6);
            $this->logoEquipe($champion, $x + $d / 2, $fin + $d / 2, $d);
            $this->pile([[$this->nomEnVedette(), 46, 800, $p->encre, 0, 3]], $x, 'g', $largeur, $fin + $d + 12, $bas);
        }
    }

    /**
     * @param  list<\GdImage>  $photos
     */
    private function photosDuTicket(array $photos, float $y, float $h, ?float $l = null): void
    {
        $n = count($photos);
        $l ??= ($this->d - $this->g - ($n - 1) * 16) / $n;

        foreach ($photos as $i => $photo) {
            $x = $this->g + $i * ($l + 16);
            $this->rect($x, $y, $l, $h, $this->palette->accent);
            $this->cadrer($photo, $x, $y, $l, $h);
        }
    }

    /**
     * @param  list<array{0: ?Equipe, 1: string, 2: ?string}>  $camps
     */
    private function affrontement(array $camps, float $haut, float $bas): void
    {
        $p = $this->palette;
        $h = $bas - $haut;
        $noms = min(96, $h * 0.32);
        $d = min($camps[0][2] === null ? 270 : 240, $h - $noms - 10);
        $cy = $haut + $d / 2 + 4;
        $tirs = $this->tirsAuBut();

        foreach ($camps as $i => [$equipe, $nom, $score]) {
            $x = $i === 0 ? 275 : self::L - 275;
            $this->logoEquipe($equipe, $x, $cy, $d);
            $this->pile([[$nom, min(32, $noms * 0.36), 800, $p->encre, 0, 2]], $x, 'c', 350, $cy + $d / 2 + 8, $bas, 0);
        }

        if ($camps[0][2] === null) {
            $this->texte('VS', min(54, $d * 0.3), 800, $p->accent, self::L / 2, $cy + min(54, $d * 0.3) * 0.47, 'c');
        } else {
            $taille = min(96, $d * 0.42);
            $this->ligne($camps[0][2].' – '.$camps[1][2], $taille, 24, 800, $p->accent, self::L / 2, $cy + $taille * 0.47, 530 - $d - 50, 'c');
            $tirs ? $this->ligne($tirs, 21, 12, 700, $p->encre, self::L / 2, $cy + $taille * 0.47 + 44, 530 - $d - 10, 'c') : null;
        }
    }

    /**
     * La souche : date, heure et lieu dans leurs cases, puis les places.
     *
     * @param  array<string, string>  $cases
     * @param  array<int, string>  $textes
     */
    private function souche(array $cases, array $textes, float $haut, float $bas): void
    {
        $p = $this->palette;
        $pas = $this->carree() ? 42 : 52;
        $fin = $bas - count($textes) * $pas;

        if ($cases) {
            $poids = array_intersect_key(['Date' => 1.35, 'Heure' => 0.8, 'Lieu' => 1.35, 'Équipe' => 1, 'Match' => 1], $cases);
            $x = $this->g;

            foreach ($cases as $nom => $valeur) {
                $l = ($this->d - $this->g) * $poids[$nom] / array_sum($poids);
                $this->texte(mb_strtoupper($nom), 16, 700, $p->encre, $x, $haut + 20, 'g', 0.6);
                $this->pile([[mb_strtoupper($valeur), $nom === 'Heure' ? 46 : 28, 800, $nom === 'Heure' ? $p->accent : $p->encre, 0, 2]], $x, 'g', $l - 24, $haut + 28, $fin, 0.25);
                $x += $l;
            }
        }

        foreach (array_values($textes) as $i => $texte) {
            $this->ligne($texte, 25, 14, $texte === $this->affiche->places ? 800 : 500, $texte === $this->affiche->places ? $p->accent : $p->encre, self::L / 2, $fin + $i * $pas + 32, $this->d - $this->g, 'c');
        }
    }

    protected function cadre(float $bas): array
    {
        [$titre, $sousTitre] = $this->titres();
        $carree = $this->carree();
        $coupe = $this->haut + ($carree ? 184 : 270) + ($sousTitre ? ($carree ? 30 : 40) : 0);
        $fond = $this->derriere($coupe);
        $this->ticket($bas + 8);
        $p = $this->palette;
        $y = $this->enseigne($this->g, $this->haut, $carree ? 70 : 96, $this->d, $p->encre);
        $this->pile([[mb_strtoupper($titre), $carree ? 60 : 88, 800, $p->accent, 0, 1], [$sousTitre, $carree ? 22 : 27, 700, $p->encre, 0, 1]], $this->g, 'g', $this->d - $this->g, $y + 10, $coupe - 14, 0.6);
        $this->detacher($coupe, $fond);

        return [$coupe + 34, $bas - 22];
    }

    /**
     * Les noms vers l'extérieur, les écussons autour du score.
     */
    protected function bandeMatch(Rencontre $rencontre, float $y, float $pas): void
    {
        $p = $this->palette;
        $precision = $this->precision($rencontre);
        $cx = self::L / 2;
        $etage = $precision === '' ? 0 : $pas * 0.24;
        $h = $pas - $etage - 12;
        $cy = $y + $etage + $h / 2;
        $d = min(74, $h * 0.92);
        $demi = $rencontre->score() === null ? 44 : 64;
        $place = ($this->d - $this->g) / 2 - $demi - 30 - $d;
        $taille = $this->tailleDesNoms($rencontre, min(29, $h * 0.38), $place);
        $this->rect($this->g, $y + $pas - 5, $this->d - $this->g, 2, $p->encre, 0, 0.14);

        if ($precision !== '') {
            $this->ligne($precision, min(19, $etage * 0.66), 10, 700, $p->encre, $cx, $y + $etage * 0.84, 820, 'c', 0.7);
        }

        $this->rect($cx - $demi, $cy - $h * 0.36, $demi * 2, $h * 0.72, $p->accent, 12);
        $centre = $rencontre->score() === null ? 'VS' : $rencontre->score_domicile.' – '.$rencontre->score_exterieur;
        $grand = min(34, $h * 0.42);
        $this->ligne($centre, $grand, 14, 800, Gd::BLANC, $cx, $cy + $grand * 0.47, $demi * 2 - 16, 'c');

        foreach ($this->duel($rencontre) as $i => [$equipe, $nom, , $perdu]) {
            $sens = $i === 0 ? -1 : 1;
            $this->logoEquipe($equipe, $cx + $sens * ($demi + 14 + $d / 2), $cy, $d);
            $this->rond($cx + $sens * ($demi + 14 + $d / 2), $cy, $d);
            $x = $cx + $sens * ($demi + 30 + $d);
            $this->ligne($nom, $taille, 12, 800, $p->encre, $x, $cy + $taille * 0.47, $place, $i === 0 ? 'd' : 'g', $perdu ? 0.5 : 1);
        }
    }

    /**
     * Fin cercle : un écusson blanc se voit sur le papier.
     */
    private function rond(float $x, float $y, float $d): void
    {
        imagearc($this->im, $this->u($x), $this->u($y), $this->u($d), $this->u($d), 0, 360, Gd::c($this->im, $this->palette->encre, 0.25));
    }

    protected function fondDeLigne(float $x, float $y, float $l, float $h, int $rang): void
    {
        $this->rect($x, $y, $l, $h, Gd::melange($this->palette->accent, Gd::BLANC, $rang % 2 ? 0.95 : 0.88), 10);
    }

    protected function caseLogo(float $x, float $y, float $cote): void {}

    protected function encreDeLigne(): array
    {
        return $this->palette->encre;
    }

    protected function fondDeCarte(float $x, float $y, float $l, float $h): void
    {
        $this->rect($x - 3, $y - 3, $l + 6, $h + 6, Gd::melange($this->palette->accent, Gd::BLANC, 0.78), 24);
        parent::fondDeCarte($x, $y, $l, $h);
    }
}
