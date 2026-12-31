<?php

namespace App\Support\Affiches;

use App\Models\Rencontre;
use App\Support\Gd;

/**
 * « Grand titre » : page claire, un bloc de couleur en haut, un titre énorme calé à gauche, des lignes fines sans cadre.
 */
final class GrandTitre extends Composition
{
    protected function estClaire(): bool
    {
        return true;
    }

    protected function fondPropre(): void
    {
        $this->rect(0, $this->h - 16, self::L, 16, $this->palette->accent);
    }

    /**
     * Seconde couleur du logo, lisible sur le bloc.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function vive(): array
    {
        return Palette::de($this->affiche->organisation)->accent;
    }

    private function bloc(float $hauteur): void
    {
        $this->rect(0, 0, self::L, $hauteur, $this->palette->accent);
    }

    protected function vedette(): void
    {
        $p = $this->palette;
        $bas = $this->pied();
        $photos = $this->photos();
        $camps = $this->camps();
        $bloc = $this->haut + ($bas - $this->haut) * ($camps ? ($photos ? 0.56 : 0.46) : ($photos ? 0.74 : 0.62));
        $this->bloc($bloc);

        if ($photos === []) {
            $this->hachures(0, $bloc, $p->sombre, 0.16);
        } elseif (count($photos) === 1) {
            // Le joueur à droite, le titre à gauche : le visage reste libre.
            $this->hachures(0, $bloc, $p->sombre, 0.16);
            $this->fondre($photos[0], 430, 650, $bloc, 230, 0);
        } else {
            $this->cadrer($photos[0], 0, 0, self::L / 2 - 5, $bloc);
            $this->cadrer($photos[1], self::L / 2 + 5, 0, self::L / 2 - 5, $bloc);
        }

        if (count($photos) === 2) {
            $this->voile(0, 260, $p->sombre, 0.7, 0);
            $this->voile($bloc * 0.45, $bloc * 0.55, $p->sombre, 0, 0.92);
        }

        $this->rect(0, $bloc, self::L, 12, $this->vive());
        $seul = count($photos) === 1;
        $haut = $this->enseigne(self::MARGE, $this->haut, 100, $seul ? 540 : self::L - self::MARGE, Gd::BLANC) + 20;
        $phase = $this->phase();

        if ($phase) {
            $this->pastille($phase, 19, self::MARGE, $bloc - 72, $this->vive(), $p->sur($this->vive()));
        }

        // Entre deux joueurs, le titre reste dans le bas : les visages ne sont pas couverts.
        $this->grandTitre(Gd::BLANC, $this->vive(), self::MARGE, 'g', $seul ? 440 : 900, count($photos) === 2 ? max($haut, $bloc * 0.62) : $haut, $bloc - ($phase ? 96 : 44), count($photos) === 2 ? 120 : 190);

        $y = $bloc + 12;
        $textes = [[$this->moment(), $camps ? 40 : 54, 800, $p->accent, 6, $this->champion() ? 1 : 2], [$this->lieu(), $camps ? 28 : 36, 700, $p->encre, 10, $this->champion() ? 1 : 2], [$this->tirsAuBut(), 24, 700, $p->encre, 8, 1], [$this->message(), 26, 500, $p->encre, 10, 3], [$this->affiche->places, 26, 800, $p->accent, 0, 2]];

        if ($champion = $this->champion()) {
            $d = min(190, ($bas - $y) * 0.7);
            $this->logoEquipe($champion, self::MARGE + $d / 2, ($y + $bas) / 2, $d);
            $x = self::MARGE + $d + 36;
            $this->pile([[$this->nomEnVedette(), 60, 800, $p->encre, 8, 2], ...$textes], $x, 'g', self::L - self::MARGE - $x, $y + 16, $bas);

            return;
        }

        if ($camps) {
            $rang = min(150, ($bas - $y) * 0.31);
            $y += 14;

            foreach ($camps as $i => [$equipe, $nom, $score]) {
                $cy = $y + $rang * ($i + 0.5);
                $d = $rang * 0.78;
                $this->logoEquipe($equipe, self::MARGE + $d / 2, $cy, $d);
                $taille = min(50, $rang * 0.42);
                $this->ligne($nom, $taille, 18, 800, $p->encre, self::MARGE + $d + 28, $cy + $taille * 0.47, 900 - $d - 28 - ($score === null ? 0 : 130));

                if ($score !== null) {
                    $this->ligne($score, $rang * 0.68, 24, 800, $p->accent, self::L - self::MARGE, $cy + $rang * 0.32, 120, 'd');
                }

                $this->rect(self::MARGE, $y + $rang * ($i + 1), 900, 2, $p->encre, 0, 0.18);
            }

            $y += 2 * $rang;
        }

        $this->pile($textes, self::MARGE, 'g', 900, $y + 14, $bas);
    }

    protected function cadre(float $bas): array
    {
        [$titre, $sousTitre] = $this->titres();
        $bloc = $this->haut + ($this->carree() ? 190 : 300);
        $this->bloc($bloc);
        $this->hachures(0, $bloc, $this->palette->sombre, 0.16);
        $this->rect(0, $bloc, self::L, 12, $this->vive());
        $haut = $this->enseigne(self::MARGE, $this->haut, $this->carree() ? 70 : 96, self::L - self::MARGE, Gd::BLANC);
        $this->pile([[mb_strtoupper($titre), $this->carree() ? 62 : 104, 800, Gd::BLANC, 2, 1], [$sousTitre, $this->carree() ? 23 : 29, 700, $this->vive(), 0, 1]], self::MARGE, 'g', 900, $haut + 12, $bloc - 18, 1);

        return [$bloc + 42, $bas];
    }

    protected function hauteurDeBande(): float
    {
        return 176;
    }

    /**
     * L'heure à gauche, les deux équipes l'une sous l'autre, les buts à droite.
     */
    protected function bandeMatch(Rencontre $rencontre, float $y, float $pas): void
    {
        $p = $this->palette;
        $heure = $rencontre->score() === null ? $rencontre->date_heure?->format('H\Hi') : null;
        $precision = $heure ? mb_strtoupper((string) $rencontre->terrain) : $this->precision($rencontre);
        $x = $this->g + ($heure ? 190 : 0);
        $petit = $precision !== '' && $pas > 96;
        $corps = $pas - ($petit ? 26 : 0) - 10;
        $rang = $corps / 2;

        if ($heure) {
            $this->ligne($heure, min(44, $pas * 0.32), 16, 800, $p->accent, $this->g, $y + $corps / 2 + min(44, $pas * 0.32) * 0.47, 170);
        }

        foreach ($this->duel($rencontre) as $i => [$equipe, $nom, $score, $perdu]) {
            $cy = $y + $rang * ($i + 0.5);
            $d = $rang * 0.82;
            $taille = min(32, $rang * 0.46);
            $this->logoEquipe($equipe, $x + $d / 2, $cy, $d);
            $this->ligne($nom, $taille, 12, 800, $p->encre, $x + $d + 18, $cy + $taille * 0.47, $this->d - $x - $d - 18 - 90, 'g', $perdu ? 0.5 : 1);

            if ($score !== null) {
                $this->texte($score, $taille * 1.2, 800, $p->accent, $this->d, $cy + $taille * 0.56, 'd', $perdu ? 0.5 : 1);
            }
        }

        if ($petit) {
            $this->ligne($precision, 15, 10, 700, $p->encre, $x, $y + $corps + 18, $this->d - $x, 'g', 0.65);
        }

        $this->rect($this->g, $y + $pas - 4, $this->d - $this->g, 2, $p->encre, 0, 0.16);
    }

    protected function fondDeLigne(float $x, float $y, float $l, float $h, int $rang): void
    {
        $this->rect($x, $y, $l, $h, $rang === 0 ? Gd::melange($this->palette->accent, Gd::BLANC, 0.84) : Gd::BLANC);
        $this->rect($x, $y + $h, $l, 2, $this->palette->encre, 0, 0.2);
    }

    protected function caseLogo(float $x, float $y, float $cote): void
    {
        $this->rect($x, $y, 7, $cote, $this->palette->accent);
    }

    protected function casePoints(float $x, float $y, float $l, float $h): void {}

    protected function encreDeLigne(): array
    {
        return $this->palette->encre;
    }

    protected function encreDesPoints(): array
    {
        return $this->palette->accent;
    }

    protected function fondDeCarte(float $x, float $y, float $l, float $h): void
    {
        $this->rect($x - 3, $y - 3, $l + 6, $h + 6, Gd::melange($this->palette->accent, Gd::BLANC, 0.78), 24);
        parent::fondDeCarte($x, $y, $l, $h);
    }
}
