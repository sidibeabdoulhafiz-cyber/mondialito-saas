<?php

namespace App\Support\Visuels;

use App\Enums\StatutRencontre;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Models\But;
use App\Models\Carton;
use App\Models\Rencontre;
use App\Support\Filigrane;
use App\Support\Gd;
use App\Support\Marque;
use App\Support\PdfImages;
use GdImage;
use Illuminate\Support\Collection;

/**
 * Résumé d'un match (repris de Mondialito Sports : ResumeMatch), épuré : papier blanc à petits carreaux très légers.
 * PDF A4 à imprimer : équipes, score (ou heure), buteurs, cartons, date, terrain et arbitre. Les buteurs servent
 * aussi à l'affiche du match.
 */
final class ResumeMatch
{
    private const GRIS = [95, 102, 125];

    private const CLAIR = [214, 219, 234];

    /**
     * PDF A4 portrait d'une page, ou null si GD n'est pas disponible.
     */
    public static function pdf(Rencontre $rencontre): ?string
    {
        if (! Gd::disponible()) {
            return null;
        }

        return PdfImages::depuisJpegs([Gd::jpeg(self::dessiner($rencontre, 1654, 2339), 92)],
            titre: 'Résumé - '.$rencontre->equipeDomicile?->nom.' - '.$rencontre->equipeExterieur?->nom);
    }

    /**
     * Buts comptés pour chaque équipe, un buteur par ligne : « Koné 12', 40' (pén.) », « Buteur inconnu ×2 ».
     *
     * @return array<int, list<string>>
     */
    public static function buteurs(Rencontre $rencontre): array
    {
        $rencontre->loadMissing('buts.joueur');
        $parEquipe = [$rencontre->equipe_domicile_id => collect(), $rencontre->equipe_exterieur_id => collect()];

        foreach ($rencontre->buts->sortBy(fn (But $but): int => $but->minute ?? 999) as $but) {
            $csc = $but->type === TypeBut::ContreSonCamp;
            $pour = $csc ? ((int) $but->equipe_id === (int) $rencontre->equipe_domicile_id ? $rencontre->equipe_exterieur_id : $rencontre->equipe_domicile_id) : $but->equipe_id;

            if (isset($parEquipe[$pour])) {
                $parEquipe[$pour]->push(['nom' => $but->joueur && ! $but->joueur->inconnu ? $but->joueur->nomComplet() : 'Buteur inconnu', 'minute' => $but->minute,
                    'note' => $csc ? 'csc' : ($but->type === TypeBut::Penalty ? 'pén.' : null)]);
            }
        }

        return array_map(fn (Collection $buts): array => $buts->groupBy(fn (array $but): string => $but['nom'].'|'.$but['note'])->map(function (Collection $groupe): string {
            $minutes = $groupe->pluck('minute')->filter(fn (?int $minute): bool => $minute !== null)->map(fn (int $minute): string => $minute."'")->implode(', ');
            $texte = $groupe->first()['nom'];

            if ($minutes !== '') {
                $texte .= ' '.$minutes;
            } elseif ($groupe->count() > 1) {
                $texte .= ' ×'.$groupe->count();
            }

            return $texte.($groupe->first()['note'] ? ' ('.$groupe->first()['note'].')' : '');
        })->values()->all(), $parEquipe);
    }

    private static function dessiner(Rencontre $rencontre, int $l, int $h): GdImage
    {
        $rencontre->loadMissing(['tournoi', 'poule', 'organisation', 'equipeDomicile', 'equipeExterieur', 'arbitre', 'cartons.joueur']);
        $k = $l / 1080;
        $u = fn (float $valeur): int => (int) round($valeur * $k);
        $encre = Gd::sombre(Gd::rgb(Marque::couleur(Marque::pour($rencontre->organisation, $rencontre->tournoi))));
        $im = Gd::toile($l, $h);
        Gd::papier($im, $u(18), 5);
        $cx = (int) ($l / 2);
        $joue = in_array($rencontre->statut, [StatutRencontre::Termine, StatutRencontre::EnCours], true) && $rencontre->score_domicile !== null;

        // En-tête : organisation, tournoi, phase
        $organisation = $rencontre->organisation?->nom ?? '';
        Gd::texte($im, $organisation, Gd::ajuster($organisation, $l - $u(140), $u(40), $u(24), 800), 800, $encre, $cx, $u(110), 'c');
        $tournoi = $rencontre->tournoi?->nom ?? '';
        Gd::texte($im, $tournoi, Gd::ajuster($tournoi, $l - $u(140), $u(26), $u(18), 700), 700, self::GRIS, $cx, $u(170), 'c');
        Gd::pastille($im, mb_strtoupper($rencontre->libellePhase()), $u(17), 800, [232, 235, 255], $encre, $cx, $u(196), 'c');

        // Bloc central centré entre l'en-tête et le pied
        $buteurs = $joue ? self::buteurs($rencontre) : [];
        $lignesMax = 12;
        $nbButeurs = $joue ? min($lignesMax, max(1, ...array_map('count', $buteurs ?: [[]]))) : 0;
        $cartonsParEquipe = $rencontre->cartons->groupBy('equipe_id')->map->count();
        $nbCartons = $joue && $rencontre->cartons->isNotEmpty() ? min(8, (int) $cartonsParEquipe->max()) : 0;
        $hauteur = $u(400) + ($joue ? $u(90) + $u(44) * $nbButeurs : 0) + ($nbCartons ? $u(80) + $u(40) * $nbCartons : 0);
        $haut = $u(250) + (int) max(0, (($h - $u(160)) - $u(250) - $hauteur) / 2);
        $yLogo = $haut + $u(110);
        $d = $u(180);

        foreach ([[$rencontre->equipeDomicile, $u(220)], [$rencontre->equipeExterieur, $l - $u(220)]] as [$equipe, $x]) {
            Gd::rond($im, $equipe?->logo, $equipe?->nom ?? '?', $x, $yLogo, $d, self::CLAIR);
            $nom = $equipe?->nom ?? 'À déterminer';
            $taille = Gd::ajuster($nom, $u(340), $u(36), $u(24), 800);

            foreach (Gd::lignes($nom, $taille, 800, $u(340), 2) as $i => $ligne) {
                Gd::texte($im, $ligne, $taille, 800, $encre, $x, $yLogo + (int) ($d / 2) + $u(62) + (int) ($i * $taille * 1.2), 'c');
            }
        }

        if ($joue) {
            Gd::texte($im, $rencontre->score_domicile.' – '.$rencontre->score_exterieur, $u(112), 800, $encre, $cx, $yLogo + $u(40), 'c');
            $tirs = $rencontre->tab_domicile !== null && $rencontre->tab_exterieur !== null ? 'Tirs au but '.$rencontre->tab_domicile.'-'.$rencontre->tab_exterieur : null;
            $sous = $rencontre->statut === StatutRencontre::EnCours ? 'EN DIRECT' : ($rencontre->texteForfait() ?? $tirs ?? 'Fin du match');
            Gd::texte($im, $sous, $u(20), 700, $rencontre->statut === StatutRencontre::EnCours ? [229, 55, 43] : self::GRIS, $cx, $yLogo + $u(92), 'c');
        } else {
            Gd::texte($im, $rencontre->date_heure ? $rencontre->date_heure->format('H\hi') : 'VS', $u(84), 800, $encre, $cx, $yLogo + $u(30), 'c');
            Gd::texte($im, $rencontre->date_heure ? ucfirst($rencontre->date_heure->translatedFormat('l j F')) : 'Date à venir', $u(22), 700, self::GRIS, $cx, $yLogo + $u(78), 'c');
        }

        $y = $yLogo + $u(300);

        if ($joue) {
            self::intertitre($im, 'BUTEURS', $y, $u, $l);
            $y += $u(60);

            foreach ([[$rencontre->equipe_domicile_id, $u(90), 'g'], [$rencontre->equipe_exterieur_id, $l - $u(90), 'd']] as [$id, $x, $ancre]) {
                $yy = $y;
                $liste = $buteurs[$id] ?? [];

                foreach (array_slice($liste, 0, $lignesMax) as $ligne) {
                    Gd::texte($im, $ligne, Gd::ajuster($ligne, $u(430), $u(26), $u(17), 700), 700, [20, 24, 40], $x, $yy, $ancre);
                    $yy += $u(44);
                }

                if (count($liste) > $lignesMax) {
                    Gd::texte($im, '+ '.(count($liste) - $lignesMax).' autre(s)', $u(18), 500, self::GRIS, $x, $yy, $ancre);
                }
            }

            $y += $u(44) * $nbButeurs + $u(30);

            if ($nbCartons) {
                self::intertitre($im, 'CARTONS', $y, $u, $l);
                $y += $u(60);

                foreach ([[$rencontre->equipe_domicile_id, $u(90), 'g'], [$rencontre->equipe_exterieur_id, $l - $u(90), 'd']] as [$id, $x, $ancre]) {
                    $yy = $y;

                    foreach ($rencontre->cartons->where('equipe_id', $id)->sortBy('minute')->take(8) as $carton) {
                        /** @var Carton $carton */
                        $couleur = $carton->type === TypeCarton::Jaune ? [234, 179, 8] : [220, 38, 38];
                        $texte = ($carton->joueur && ! $carton->joueur->inconnu ? $carton->joueur->nomComplet() : 'Joueur inconnu')
                            .($carton->minute ? ' '.$carton->minute."'" : '').($carton->type === TypeCarton::DeuxiemeJaune ? ' (2e jaune)' : '');
                        $largeur = Gd::largeur($texte, $u(22), 700);
                        $bx = $ancre === 'g' ? $x : $x - $largeur - $u(30);
                        imagefilledrectangle($im, $bx, $yy - $u(22), $bx + $u(16), $yy + $u(2), Gd::c($im, $couleur));
                        Gd::texte($im, $texte, $u(22), 700, [20, 24, 40], $ancre === 'g' ? $x + $u(30) : $x, $yy, $ancre);
                        $yy += $u(40);
                    }
                }
            }
        }

        // Pied : date, terrain, arbitre, site
        $infos = collect([
            $rencontre->date_heure ? ucfirst($rencontre->date_heure->translatedFormat('l j F Y')).($joue ? '' : ' à '.$rencontre->date_heure->format('H\hi')) : null,
            $rencontre->terrain,
            $rencontre->arbitre ? 'Arbitre : '.trim($rencontre->arbitre->prenom.' '.$rencontre->arbitre->nom) : null,
        ])->filter()->implode('  ·  ');
        imageline($im, $u(90), $h - $u(140), $l - $u(90), $h - $u(140), Gd::c($im, self::CLAIR));

        if ($infos !== '') {
            Gd::texte($im, $infos, Gd::ajuster($infos, $l - $u(180), $u(22), $u(15), 500), 500, self::GRIS, $cx, $h - $u(92), 'c');
        }

        Gd::texte($im, ($rencontre->organisation?->slug ? $rencontre->organisation->slug.'.' : '').config('app.domaine'), $u(18), 800, $encre, $cx, $h - $u(52), 'c');
        Filigrane::surImage($im, $rencontre->organisation, $u(14), self::GRIS, $cx, $h - $u(22), 'c');

        return $im;
    }

    /**
     * @param  callable(float): int  $u
     */
    private static function intertitre(GdImage $im, string $texte, int $y, callable $u, int $l): void
    {
        imageline($im, $u(90), $y, $l - $u(90), $y, Gd::c($im, self::CLAIR));
        Gd::pastille($im, $texte, $u(15), 800, [255, 255, 255], self::GRIS, (int) ($l / 2), $y + $u(8), 'c');
    }
}
