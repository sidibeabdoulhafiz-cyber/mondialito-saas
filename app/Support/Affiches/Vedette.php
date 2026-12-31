<?php

namespace App\Support\Affiches;

use App\Enums\TypeAffiche;
use App\Models\Equipe;
use App\Support\Gd;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Outils des affiches avec un joueur, deux équipes ou un grand titre.
 */
trait Vedette
{
    /**
     * @return list<GdImage>
     */
    protected function photos(): array
    {
        return array_values(array_filter(array_map(
            // Un brouillon donne l'adresse complète de la photo qui vient d'être envoyée.
            fn (string $chemin): ?GdImage => PhotoAffiche::ouvrir(is_file($chemin) ? $chemin : Storage::disk('local')->path($chemin)), $this->affiche->photos ?? [])));
    }

    /**
     * Phrase de l'organisateur ; un remerciement sans phrase dit à qui il s'adresse.
     */
    protected function message(): ?string
    {
        return $this->affiche->message ?? ($this->affiche->type === TypeAffiche::Remerciement ? 'Aux équipes, aux bénévoles, aux partenaires et au public.' : null);
    }

    /**
     * L'équipe mise à l'honneur : le champion, ou celle de l'homme du match.
     */
    protected function champion(): ?Equipe
    {
        return match ($this->affiche->type) {
            TypeAffiche::Champion => $this->affiche->tournoi->champion,
            TypeAffiche::HommeDuMatch => $this->affiche->equipeDuJoueur(),
            default => null,
        };
    }

    protected function nomEnVedette(): string
    {
        return mb_strtoupper((string) ($this->affiche->type === TypeAffiche::HommeDuMatch ? $this->affiche->nomDuJoueur() : $this->champion()?->nom));
    }

    /**
     * Photo qui remplit son cadre sans être déformée ; le haut, où se trouve le visage, est gardé.
     */
    protected function cadrer(GdImage $photo, float $x, float $y, float $l, float $h): void
    {
        [$pl, $ph] = [$this->u($l), $this->u($h)];
        $ratio = max($pl / imagesx($photo), $ph / imagesy($photo));
        [$cl, $ch] = [(int) ($pl / $ratio), (int) ($ph / $ratio)];
        $cadrage = ['gauche' => 0.0, 'droite' => 1.0][$this->affiche->cadrage] ?? 0.5;
        imagecopyresampled($this->im, $photo, $this->u($x), $this->u($y), (int) ((imagesx($photo) - $cl) * $cadrage), (int) ((imagesy($photo) - $ch) * 0.1), $pl, $ph, $cl, $ch);
    }

    /**
     * Voile vertical de la zone, de $de (haut) à $a (bas).
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    protected function voile(float $y, float $h, array $rgb, float $de, float $a): void
    {
        Gd::voile($this->im, 0, $this->u($y), imagesx($this->im), $this->u($h), $rgb, $de, $a);
    }

    /**
     * Pile de textes réduite jusqu'à tenir dans sa zone. Chaque texte : contenu, taille, graisse, couleur, espace après,
     * lignes au plus. $place : 0 en haut de la zone, 0.5 au milieu, 1 en bas. Renvoie la ligne du bas.
     *
     * @param  list<array{0: ?string, 1: float, 2: int, 3: array{0: int, 1: int, 2: int}, 4?: float, 5?: int}>  $textes
     */
    protected function pile(array $textes, float $x, string $ancre, float $largeur, float $haut, float $bas, float $place = 0.5): float
    {
        $textes = array_values(array_filter($textes, fn (array $texte): bool => filled($texte[0])));

        for ($k = 1.0; ; $k -= 0.05) {
            $total = 0;
            $lignes = [];

            foreach ($textes as $i => [$texte, $taille, $graisse]) {
                if (($textes[$i][5] ?? 2) === 1) {
                    // Une seule ligne : le texte rétrécit au lieu d'être coupé.
                    $taille = $textes[$i][1] = min($taille, Gd::ajuster($texte, $this->u($largeur), $this->u($taille * $k), $this->u($taille * $k * 0.45), $graisse) * self::L / imagesx($this->im) / $k);
                }

                $lignes[$i] = Gd::lignes($texte, $this->u($taille * $k), $graisse, $this->u($largeur), $textes[$i][5] ?? 2);
                $total += count($lignes[$i]) * $taille * $k * 1.3 + ($textes[$i][4] ?? 8) * $k;
            }

            if ($total <= $bas - $haut || $k <= 0.45) {
                break;
            }
        }

        $y = $haut + max(0, $bas - $haut - $total) * $place;

        foreach ($textes as $i => [, $taille, $graisse, $rgb]) {
            foreach ($lignes[$i] as $texte) {
                $this->ligne($texte, $taille * $k, $taille * $k * 0.5, $graisse, $rgb, $x, $y + $taille * $k * 1.05, $largeur, $ancre);
                $y += $taille * $k * 1.3;
            }

            $y += ($textes[$i][4] ?? 8) * $k;
        }

        return $y;
    }

    /**
     * Titre en grandes lignes qui prennent toute la largeur, réduites jusqu'à tenir en hauteur. Renvoie la ligne du bas.
     *
     * @param  array{0: int, 1: int, 2: int}  $premiere
     * @param  array{0: int, 1: int, 2: int}  $suite
     */
    protected function grandTitre(array $premiere, array $suite, float $x, string $ancre, float $largeur, float $haut, float $bas, float $max = 170, float $place = 1, bool $uneLigne = false): float
    {
        $mots = $uneLigne ? [implode(' ', $this->titre())] : $this->titre();

        do {
            $tailles = array_map(fn (string $mot): float => Gd::ajuster($mot, $this->u($largeur), $this->u($max), $this->u(26), 800) * self::L / imagesx($this->im), $mots);
            $total = array_sum($tailles) * 1.16;
            $max *= 0.93;
        } while ($total > $bas - $haut && $max > 30);

        $y = $haut + max(0, $bas - $haut - $total) * $place;

        foreach ($mots as $i => $mot) {
            $this->texte($mot, $tailles[$i], 800, $i === 0 ? $premiere : $suite, $x, $y + $tailles[$i] * 1.02, $ancre);
            $y += $tailles[$i] * 1.16;
        }

        return $y;
    }

    /**
     * Petit texte dans une étiquette pleine. Renvoie sa largeur.
     *
     * @param  array{0: int, 1: int, 2: int}  $fond
     * @param  array{0: int, 1: int, 2: int}  $encre
     */
    protected function pastille(string $texte, float $taille, float $x, float $y, array $fond, array $encre, string $ancre = 'g', float $rayon = 8, float $largeurMax = 860): float
    {
        $taille = Gd::ajuster($texte, $this->u($largeurMax - $taille * 1.8), $this->u($taille), $this->u(12), 800) * self::L / imagesx($this->im);
        $l = Gd::largeur($texte, $this->u($taille), 800) * self::L / imagesx($this->im) + $taille * 1.8;
        $x -= match ($ancre) {
            'c' => $l / 2, 'd' => $l, default => 0
        };
        $this->rect($x, $y, $l, $taille * 2, $fond, $rayon);
        $this->texte($texte, $taille, 800, $encre, $x + $l / 2, $y + $taille * 1.47, 'c');

        return $l;
    }

    protected function tirsAuBut(): ?string
    {
        $rencontre = $this->affiche->rencontre;

        return $this->affiche->type === TypeAffiche::Resultat && $rencontre?->tab_domicile !== null ? 'Tirs au but : '.$rencontre->tab_domicile.' – '.$rencontre->tab_exterieur : null;
    }

    /**
     * Les deux équipes du match, avec leur score s'il est joué.
     *
     * @return list<array{0: ?Equipe, 1: string, 2: ?string}>
     */
    protected function camps(): array
    {
        $rencontre = $this->affiche->rencontre;
        $joue = $this->affiche->type === TypeAffiche::Resultat;

        return $rencontre && $this->affiche->type->demandeUnMatch() && $this->affiche->type !== TypeAffiche::HommeDuMatch ? [
            [$rencontre->equipeDomicile, mb_strtoupper($rencontre->equipeDomicile?->nom ?? 'À déterminer'), $joue ? (string) $rencontre->score_domicile : null],
            [$rencontre->equipeExterieur, mb_strtoupper($rencontre->equipeExterieur?->nom ?? 'À déterminer'), $joue ? (string) $rencontre->score_exterieur : null],
        ] : [];
    }

    /**
     * Pose une photo dont un côté disparaît peu à peu dans le fond.
     */
    protected function fondre(GdImage $photo, float $x, float $l, float $h, float $fonduGauche, float $fonduDroite): void
    {
        $couche = Gd::toile($this->u($l), $this->u($h));
        // Le fond de l'affiche passe derrière une photo sans fond.
        imagecopy($couche, $this->im, 0, 0, $this->u($x), 0, imagesx($couche), imagesy($couche));
        $ratio = max(imagesx($couche) / imagesx($photo), imagesy($couche) / imagesy($photo));
        $cl = (int) (imagesx($couche) / $ratio);
        $ch = (int) (imagesy($couche) / $ratio);
        $cadrage = ['gauche' => 0.0, 'droite' => 1.0][$this->affiche->cadrage] ?? 0.5;
        imagecopyresampled($couche, $photo, 0, 0, (int) ((imagesx($photo) - $cl) * $cadrage), (int) ((imagesy($photo) - $ch) * 0.1), imagesx($couche), imagesy($couche), $cl, $ch);
        // Teinte commune posée sur la photo seule : aucun bord ne se voit.
        imagefilledrectangle($couche, 0, 0, imagesx($couche), imagesy($couche), Gd::c($couche, $this->estClaire() ? $this->palette->accent : $this->palette->fond, 0.12));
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
    protected function bas(float $part, float $force = 0.94): void
    {
        $rgb = $this->estClaire() ? $this->palette->fond : $this->palette->sombre;
        $debut = $this->h * (1 - $part);
        $milieu = $this->h * (1 - $part * 0.45);
        Gd::voile($this->im, 0, $this->u($debut), imagesx($this->im), $this->u($milieu - $debut), $rgb, 0, $force);
        Gd::voile($this->im, 0, $this->u($milieu), imagesx($this->im), $this->u($this->h - $milieu) + 2, $rgb, $force, $force);
    }

    protected function lumiere(float $x, float $y, float $rayon): void
    {
        $lueur = Gd::melange($this->palette->fond, Gd::BLANC, 0.5);

        for ($r = $rayon; $r > 0; $r -= 8) {
            imagefilledellipse($this->im, $this->u($x), $this->u($y), $this->u($r * 2), $this->u($r * 2), Gd::c($this->im, $lueur, 0.016));
        }
    }

    /**
     * Titre découpé en lignes équilibrées.
     *
     * @return list<string>
     */
    protected function titre(): array
    {
        $titre = $this->affiche->titre ?? match ($this->affiche->type) {
            TypeAffiche::Match => 'Jour de match',
            TypeAffiche::Resultat => 'Score final',
            TypeAffiche::Champion => 'Champion',
            TypeAffiche::HommeDuMatch => 'Homme du match',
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
     * Équipe, numéro et buts du joueur, puis le score du match.
     *
     * @return array{0: string, 1: null, 2: string}
     */
    private function exploit(): array
    {
        $rencontre = $this->affiche->rencontre;
        $buts = $this->affiche->butsDuJoueur();
        $numero = $this->affiche->joueur?->numero;

        return [mb_strtoupper(collect([$this->affiche->equipeDuJoueur()?->nom, $numero ? 'N°'.$numero : null, $buts ? $buts.' but'.($buts > 1 ? 's' : '') : null])->filter()->implode(' · ')), null,
            $rencontre->equipeDomicile?->nom.' '.$rencontre->score_domicile.' – '.$rencontre->score_exterieur.' '.$rencontre->equipeExterieur?->nom];
    }

    /**
     * Seulement ce qui est connu : une date ou un lieu absent n'apparaît pas.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    protected function quandEtOu(): array
    {
        $tournoi = $this->affiche->tournoi;

        if ($this->affiche->type === TypeAffiche::HommeDuMatch) {
            return $this->exploit();
        }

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
