<?php

namespace App\Support\Affiches;

use App\Enums\TypeAffiche;
use App\Support\Gd;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Affiches avec un joueur en vedette : match, résultat, tournoi, remerciement. Une photo : le joueur à droite, les textes
 * à gauche. Deux photos : face à face. Sans photo : les logos au centre.
 */
final class DessinDeMatch extends Dessin
{
    protected function corps(): void
    {
        $photos = array_values(array_filter(array_map(fn (string $chemin): ?GdImage => Gd::charger(Storage::disk('local')->path($chemin)), $this->affiche->photos ?? [])));

        match (count($photos)) {
            0 => null,
            1 => $this->joueur($photos[0]),
            default => $this->faceAFace($photos[0], $photos[1]),
        };

        $bas = $this->pied();
        $colonne = count($photos) === 1;
        $haut = $this->entete($colonne) + 34;

        if (count($photos) === 2) {
            // Les visages restent libres : les textes tiennent dans le bas.
            $haut = max($haut, $this->h * 0.52);
        }

        $largeur = $colonne ? 450 : self::L - 2 * self::MARGE;
        // Réduit l'ensemble jusqu'à ce qu'il tienne : rien ne déborde sur les marges ou le pied.
        $k = 1.0;
        $blocs = $this->blocs($k, $largeur, $colonne, count($photos));

        while (array_sum(array_column($blocs, 0)) > $bas - $haut && $k > 0.45) {
            $k -= 0.04;
            $blocs = $this->blocs($k, $largeur, $colonne, count($photos));
        }

        $libre = max(0, $bas - $haut - array_sum(array_column($blocs, 0)));
        $y = $haut + $libre * (count($photos) === 2 ? 1 : 0.5);

        foreach ($blocs as [$hauteur, $dessiner]) {
            $dessiner($y);
            $y += $hauteur;
        }
    }

    /**
     * Le joueur occupe la droite ; son bord gauche se fond dans la couleur, sans ligne visible.
     */
    private function joueur(GdImage $photo): void
    {
        $x = 440;
        $l = self::L - $x;

        if (PhotoAffiche::estDetouree($photo)) {
            $this->lumiere(self::L * 0.72, $this->h * 0.42, 460);
            $h = $this->h * 0.86;
            $ratio = max($h / imagesy($photo), ($l + 60) / imagesx($photo));
            $ratio = min($ratio, 1.08 * ($l + 60) / imagesx($photo));
            [$nl, $nh] = [imagesx($photo) * $ratio, imagesy($photo) * $ratio];
            imagecopyresampled($this->im, $photo, $this->u($x + ($l - $nl) / 2 + 50), $this->u($this->h - $nh), 0, 0, $this->u($nl), $this->u($nh), imagesx($photo), imagesy($photo));
        } else {
            $this->fondre($photo, $x, $l, $this->h, 260, 0);
        }

        $this->bas(0.34);
    }

    private function faceAFace(GdImage $gauche, GdImage $droite): void
    {
        $this->fondre($gauche, 0, 600, $this->h * 0.78, 0, 130);
        $this->fondre($droite, 480, 600, $this->h * 0.78, 130, 0);
        $this->bas(0.58, 1.0);
        Gd::voile($this->im, 0, 0, imagesx($this->im), $this->u(240), $this->palette->fond, 0.75, 0);
    }

    /**
     * Pose une photo dont un côté disparaît peu à peu dans le fond.
     */
    private function fondre(GdImage $photo, float $x, float $l, float $h, float $fonduGauche, float $fonduDroite): void
    {
        $couche = Gd::toile($this->u($l), $this->u($h));
        $ratio = max(imagesx($couche) / imagesx($photo), imagesy($couche) / imagesy($photo));
        $cl = (int) (imagesx($couche) / $ratio);
        $ch = (int) (imagesy($couche) / $ratio);
        $cadrage = ['gauche' => 0.0, 'droite' => 1.0][$this->affiche->cadrage] ?? 0.5;
        imagecopyresampled($couche, $photo, 0, 0, (int) ((imagesx($photo) - $cl) * $cadrage), (int) ((imagesy($photo) - $ch) * 0.1), imagesx($couche), imagesy($couche), $cl, $ch);
        // Teinte commune posée sur la photo seule : aucun bord ne se voit.
        imagefilledrectangle($couche, 0, 0, imagesx($couche), imagesy($couche), Gd::c($couche, $this->palette->fond, 0.12));
        $pas = 3;

        for ($i = 0; $i < imagesx($couche); $i += $pas) {
            $part = min(1, $fonduGauche > 0 ? $i / $this->u($fonduGauche) : 1, $fonduDroite > 0 ? (imagesx($couche) - $i) / $this->u($fonduDroite) : 1);
            // Départ et arrivée en douceur.
            $part = $part * $part * (3 - 2 * $part);
            imagecopymerge($this->im, $couche, $this->u($x) + $i, 0, $i, 0, min($pas, imagesx($couche) - $i), imagesy($couche), (int) round($part * 100));
        }
    }

    /**
     * Bas fondu dans la couleur : le bord de la photo ne se voit pas et le pied reste lisible.
     */
    private function bas(float $part, float $force = 0.94): void
    {
        $rgb = $this->modele->est_clair ? $this->palette->fond : $this->palette->sombre;
        $debut = $this->h * (1 - $part);
        $milieu = $this->h * (1 - $part * 0.45);
        Gd::voile($this->im, 0, $this->u($debut), imagesx($this->im), $this->u($milieu - $debut), $rgb, 0, $force);
        Gd::voile($this->im, 0, $this->u($milieu), imagesx($this->im), $this->u($this->h - $milieu) + 2, $rgb, $force, $force);
    }

    private function lumiere(float $x, float $y, float $rayon): void
    {
        $lueur = Gd::melange($this->palette->fond, Gd::BLANC, 0.5);

        for ($r = $rayon; $r > 0; $r -= 8) {
            imagefilledellipse($this->im, $this->u($x), $this->u($y), $this->u($r * 2), $this->u($r * 2), Gd::c($this->im, $lueur, 0.016));
        }
    }

    /**
     * Logo de l'organisateur et nom du tournoi. Renvoie la ligne du bas.
     */
    private function entete(bool $colonne): float
    {
        $tournoi = $this->affiche->type === TypeAffiche::Tournoi ? $this->affiche->organisation->nom : $this->affiche->tournoi->nom;

        if ($colonne) {
            $largeur = $this->logo(self::MARGE, $this->haut, 104);
            $x = self::MARGE + ($largeur ? $largeur + 22 : 0);
            $lignes = Gd::lignes($tournoi, $this->u(23), 700, $this->u(570 - $x), 3);

            foreach ($lignes as $i => $ligne) {
                $this->texte($ligne, 23, 700, $this->palette->encre, $x, $this->haut + 62 + ($i - (count($lignes) - 1) / 2) * 32);
            }

            return $this->haut + 104;
        }

        $largeur = $this->logo(self::L / 2, $this->haut, 116, 'c');
        $y = $this->haut + ($largeur ? 156 : 30);

        if (count($this->affiche->photos ?? []) === 2) {
            // Entre deux visages, seul le logo a sa place : le nom du tournoi passe dans les textes.
            return $this->haut + 116;
        }

        $this->ligne($tournoi, 27, 18, 700, $this->palette->encre, self::L / 2, $y, self::L - 2 * self::MARGE, 'c');

        return $y + 10;
    }

    /**
     * Blocs de texte de haut en bas : hauteur et tracé. $k réduit toutes les tailles ensemble.
     *
     * @return list<array{0: float, 1: callable(float): void}>
     */
    private function blocs(float $k, float $largeur, bool $colonne, int $photos): array
    {
        $x = $colonne ? self::MARGE : self::L / 2;
        $ancre = $colonne ? 'g' : 'c';
        $p = $this->palette;
        $rencontre = $this->affiche->rencontre;
        $blocs = [];
        $ligne = function (?string $texte, float $taille, int $graisse, array $rgb, float $apres = 10, int $max = 2) use (&$blocs, $k, $x, $ancre, $largeur): void {
            if (blank($texte)) {
                return;
            }

            $lignes = Gd::lignes($texte, $this->u($taille * $k), $graisse, $this->u($largeur), $max);
            $pas = $taille * $k * 1.32;
            $blocs[] = [count($lignes) * $pas + $apres * $k, function (float $y) use ($lignes, $taille, $graisse, $rgb, $k, $x, $ancre, $largeur, $pas): void {
                foreach ($lignes as $i => $texte) {
                    $this->ligne($texte, $taille * $k, $taille * $k * 0.5, $graisse, $rgb, $x, $y + $taille * $k * 1.05 + $i * $pas, $largeur, $ancre);
                }
            }];
        };

        if ($rencontre && $photos === 2) {
            $blocs[] = $this->etiquette(mb_strtoupper($rencontre->libellePhase()), $k, $x, $colonne);
        }

        $titre = $photos === 2 && mb_strlen(implode(' ', $this->titre())) <= 24 ? [implode(' ', $this->titre())] : $this->titre();

        foreach ($titre as $i => $mot) {
            // Titre court : chaque ligne prend toute la largeur de la colonne, comme un bloc.
            $max = $colonne ? 150 : ($photos === 2 ? 76 : 112);
            $taille = Gd::ajuster($mot, $this->u($largeur), $this->u($max * $k), $this->u(30), 800) * self::L / imagesx($this->im);
            $blocs[] = [$taille * 1.16, fn (float $y) => $this->texte($mot, $taille, 800, $i === 0 && count($titre) > 1 ? $p->encre : $p->accent, $x, $y + $taille, $ancre)];
        }

        $blocs[] = [24 * $k, fn () => null];

        if ($rencontre) {
            if ($photos < 2) {
                $blocs[] = $this->etiquette(mb_strtoupper($rencontre->libellePhase()), $k, $x, $colonne);
            }

            $blocs[] = $this->ecussons($k, $largeur, $colonne, $photos);

            if ($colonne) {
                $ligne(mb_strtoupper($rencontre->equipeDomicile?->nom ?? 'À déterminer'), 34, 800, $p->encre, 0, 3);
                $ligne('contre', 22, 500, $p->encre, 7);
                $ligne(mb_strtoupper($rencontre->equipeExterieur?->nom ?? 'À déterminer'), 34, 800, $p->encre, 24, 3);
            }
        }

        [$quand, $heure, $ou] = $this->quandEtOu();
        $colonne ? $ligne($quand, 32, 800, $p->accent, 2) : $ligne(collect([$quand, $heure])->filter()->implode(' · '), 38, 800, $p->accent, 4);
        $colonne ? $ligne($heure, 32, 800, $p->accent, 4) : null;
        $ligne($ou, 26, 700, $p->encre, $photos === 2 ? 2 : 12);
        $ligne($photos === 2 ? $this->affiche->tournoi->nom : null, 24, 500, $p->encre, 10, 1);
        $ligne($this->affiche->message, 26, 500, $p->encre, 14, 3);

        if ($this->affiche->places) {
            $lignes = Gd::lignes($this->affiche->places, $this->u(23 * $k), 800, $this->u($largeur - 44), 2);
            $h = count($lignes) * 32 * $k + 26 * $k;
            $blocs[] = [$h + 14 * $k, function (float $y) use ($lignes, $k, $x, $colonne, $h, $p): void {
                $l = max(array_map(fn (string $texte): int => Gd::largeur($texte, $this->u(23 * $k), 800), $lignes)) * self::L / imagesx($this->im) + 44;
                $gauche = $colonne ? $x : $x - $l / 2;
                $this->rect($gauche, $y + 8 * $k, $l, $h, $p->accent, 14);

                foreach ($lignes as $i => $texte) {
                    $this->texte($texte, 23 * $k, 800, $p->sur($p->accent), $gauche + $l / 2, $y + (8 + 13 + 24 + $i * 32) * $k, 'c');
                }
            }];
        }

        return $blocs;
    }

    /**
     * @return array{0: float, 1: callable(float): void}
     */
    private function etiquette(string $texte, float $k, float $x, bool $colonne): array
    {
        return [56 * $k, function (float $y) use ($texte, $k, $x, $colonne): void {
            $l = Gd::largeur($texte, $this->u(19 * $k), 800) * self::L / imagesx($this->im) + 34 * $k;
            $gauche = $colonne ? $x : $x - $l / 2;
            $this->rect($gauche, $y, $l, 38 * $k, $this->palette->accent, 7);
            $this->texte($texte, 19 * $k, 800, $this->palette->sur($this->palette->accent), $gauche + $l / 2, $y + 28 * $k, 'c');
        }];
    }

    /**
     * Les deux écussons ; entre eux, le score s'il y en a un.
     *
     * @return array{0: float, 1: callable(float): void}
     */
    private function ecussons(float $k, float $largeur, bool $colonne, int $photos): array
    {
        $rencontre = $this->affiche->rencontre;
        $score = $this->affiche->type === TypeAffiche::Resultat ? $rencontre->score_domicile.' – '.$rencontre->score_exterieur : null;
        $d = ($colonne ? 138 : ($photos === 2 ? 130 : 250)) * $k;
        $noms = $colonne ? 0 : 92 * $k;
        $tirs = $score !== null && $rencontre->tab_domicile !== null ? 'Tirs au but : '.$rencontre->tab_domicile.' – '.$rencontre->tab_exterieur : null;

        return [$d + $noms + 26 * $k + ($tirs && $colonne ? 34 * $k : 0), function (float $y) use ($rencontre, $score, $d, $k, $colonne, $tirs, $photos): void {
            $ecart = $colonne ? ($score ? 450 - $d : $d + 44 * $k) : ($photos === 2 ? 560 : 500);
            $gauche = $colonne ? self::MARGE + $d / 2 : self::L / 2 - $ecart / 2;
            $milieu = $gauche + $ecart / 2;
            $cy = $y + $d / 2;
            $this->logoEquipe($rencontre->equipeDomicile, $gauche, $cy, $d);
            $this->logoEquipe($rencontre->equipeExterieur, $gauche + $ecart, $cy, $d);

            if ($score !== null) {
                $taille = ($colonne ? 62 : 92) * $k;
                $this->ligne($score, $taille, 24, 800, $this->palette->encre, $milieu, $cy + $taille * 0.46, $ecart - $d - 16, 'c');
            } elseif ($colonne) {
                $this->rect($milieu - 1.5, $y + 8, 3, $d - 16, $this->palette->encre, 0, 0.7);
            } else {
                $this->texte('VS', 58 * $k, 800, $this->palette->accent, $milieu, $cy + 27 * $k, 'c');
            }

            if ($tirs) {
                $this->ligne($tirs, 20 * $k, 12, 700, $this->palette->encre, $milieu, $colonne ? $y + $d + 32 * $k : $cy + 84 * $k, $colonne ? 300 : $ecart - $d, 'c');
            }

            if (! $colonne) {
                foreach ([[$rencontre->equipeDomicile, $gauche], [$rencontre->equipeExterieur, $gauche + $ecart]] as [$equipe, $x]) {
                    foreach (Gd::lignes(mb_strtoupper($equipe?->nom ?? 'À déterminer'), $this->u(27 * $k), 800, $this->u(380), 2) as $i => $texte) {
                        $this->ligne($texte, 27 * $k, 14, 800, $this->palette->encre, $x, $y + $d + (42 + $i * 36) * $k, 380, 'c');
                    }
                }
            }
        }];
    }

    /**
     * Titre découpé en lignes équilibrées.
     *
     * @return list<string>
     */
    private function titre(): array
    {
        $titre = $this->affiche->titre ?? match ($this->affiche->type) {
            TypeAffiche::Match => 'Jour de match',
            TypeAffiche::Resultat => 'Score final',
            TypeAffiche::Tournoi => $this->affiche->tournoi->nom,
            default => 'Merci',
        };
        $mots = preg_split('/\s+/u', mb_strtoupper($titre)) ?: [];

        if (count($mots) === 1) {
            return $mots;
        }

        $nombre = mb_strlen($titre) > 34 ? 4 : (mb_strlen($titre) > 18 ? 3 : 2);
        $cible = mb_strlen($titre) / $nombre;
        $lignes = [''];

        foreach ($mots as $mot) {
            $derniere = count($lignes) - 1;
            $essai = trim($lignes[$derniere].' '.$mot);

            if ($lignes[$derniere] !== '' && mb_strlen($essai) > $cible + 2 && count($lignes) < $nombre) {
                $lignes[] = $mot;
            } else {
                $lignes[$derniere] = $essai;
            }
        }

        return $lignes;
    }

    /**
     * Seulement ce qui est connu : une date ou un lieu absent n'apparaît pas.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function quandEtOu(): array
    {
        $tournoi = $this->affiche->tournoi;

        if ($rencontre = $this->affiche->rencontre) {
            return [$rencontre->date_heure ? mb_strtoupper($rencontre->date_heure->translatedFormat('l j F')) : null,
                $rencontre->date_heure && $this->affiche->type === TypeAffiche::Match ? $rencontre->date_heure->format('H\Hi') : null, $rencontre->terrain ?: $tournoi->lieu];
        }

        if ($this->affiche->type !== TypeAffiche::Tournoi) {
            return [null, null, null];
        }

        $debut = $tournoi->date_debut;
        $fin = $tournoi->date_fin;

        return [$debut ? mb_strtoupper(match (true) {
            ! $fin || $fin->isSameDay($debut) => $debut->translatedFormat('l j F Y'),
            $fin->isSameMonth($debut) => 'Du '.$debut->translatedFormat('j').' au '.$fin->translatedFormat('j F Y'),
            default => 'Du '.$debut->translatedFormat('j F').' au '.$fin->translatedFormat('j F Y'),
        }) : null, null, $tournoi->lieu];
    }
}
