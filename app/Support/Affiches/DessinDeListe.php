<?php

namespace App\Support\Affiches;

use App\Enums\TypeAffiche;
use App\Models\Equipe;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Support\Gd;
use App\Support\Tournois\Classement;

/**
 * Affiches en liste, centrées et dans les marges : programme des matchs, poules, classements, tableau final, partenaires.
 */
final class DessinDeListe extends Dessin
{
    protected function corps(): void
    {
        $bas = $this->pied();
        $haut = $this->entete() + 30;

        match ($this->affiche->type) {
            TypeAffiche::Programme => $this->programme($haut, $bas),
            TypeAffiche::Tableau => $this->tableau($haut, $bas),
            TypeAffiche::Partenaires => $this->partenaires($haut, $bas),
            default => $this->poules($haut, $bas),
        };
    }

    private function entete(): float
    {
        [$titre, $sousTitre] = $this->titres();
        $carre = $this->h < 1200;
        $largeur = $this->logo(self::L / 2, $this->haut, $carre ? 90 : 116, 'c');
        $y = $this->haut + ($largeur ? ($carre ? 122 : 156) : 26);
        $this->ligne($this->affiche->tournoi->nom, $carre ? 22 : 26, 16, 700, $this->palette->encre, self::L / 2, $y, 860, 'c');
        $taille = $carre ? 58 : 78;
        $y += $taille + 24;
        $this->ligne(mb_strtoupper($titre), $taille, 34, 800, $this->palette->accent, self::L / 2, $y, 860, 'c');

        if ($sousTitre) {
            $y += $carre ? 40 : 48;
            $this->ligne($sousTitre, $carre ? 23 : 27, 16, 700, $this->palette->encre, self::L / 2, $y, 860, 'c', 0.92);
        }

        return $y;
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function titres(): array
    {
        $poule = $this->affiche->poule?->nom;
        $jour = $this->affiche->jour ? ucfirst($this->affiche->jour->translatedFormat('l j F Y')) : null;
        [$titre, $sousTitre] = match ($this->affiche->type) {
            TypeAffiche::Programme => ['Programme', $jour],
            TypeAffiche::Poules => [$poule ?? 'Les poules', null],
            TypeAffiche::Classement => ['Classement', $poule],
            TypeAffiche::Tableau => ['Phase finale', null],
            default => ['Nos partenaires', null],
        };

        return [$this->affiche->titre ?? $titre, $this->affiche->message ?? $sousTitre];
    }

    /**
     * Une bande par match : l'heure et le terrain au-dessus, les logos aux deux bouts, VS ou le score au milieu.
     */
    private function programme(float $haut, float $bas): void
    {
        $rencontres = Contenu::programme($this->affiche);
        $tient = max(1, (int) floor(($bas - $haut) / 80));
        $restent = $rencontres->count() - $tient;

        if ($restent > 0) {
            $bas -= 44;
            $tient = max(1, (int) floor(($bas - $haut) / 80));
            $restent = $rencontres->count() - $tient;
            $this->texte('Et '.$restent.' autre'.($restent > 1 ? 's' : '').' match'.($restent > 1 ? 's' : '').' : programme complet sur notre site', 20, 700, $this->palette->encre, self::L / 2, $bas + 34, 'c');
        }

        $rencontres = $rencontres->take($tient)->values();
        $pas = min(128, ($bas - $haut) / max(1, $rencontres->count()));
        $y = $haut + ($bas - $haut - $pas * $rencontres->count()) / 2;

        foreach ($rencontres as $rencontre) {
            $this->bandeMatch($rencontre, $y, $pas);
            $y += $pas;
        }
    }

    private function bandeMatch(Rencontre $rencontre, float $y, float $pas): void
    {
        $p = $this->palette;
        [$g, $d, $cx] = [self::MARGE, self::L - self::MARGE, self::L / 2];
        $onglet = $pas * 0.29;
        $barre = $pas * 0.52;
        $haut = $y + $onglet;
        $quand = collect([$rencontre->date_heure?->format('H\Hi'), $rencontre->terrain])->filter()->implode(' · ');

        if ($quand !== '') {
            $this->forme([[$cx - 178, $y], [$cx + 178, $y], [$cx + 192, $haut], [$cx - 192, $haut]], $p->accent);
            $this->ligne(mb_strtoupper($quand), $onglet * 0.62, 11, 800, $p->sur($p->accent), $cx, $y + $onglet * 0.8, 330, 'c');
        }

        $tuile = $barre * 1.28;
        $this->forme([[$g + $tuile * 0.6, $haut], [$d - $tuile * 0.6, $haut], [$d - $tuile * 0.6, $haut + $barre], [$g + $tuile * 0.6, $haut + $barre]], $p->barre);
        $debord = $barre * 0.09;
        $this->forme([[$g + $tuile * 0.16, $haut - $debord], [$g + $tuile, $haut - $debord], [$g + $tuile, $haut + $barre + $debord], [$g, $haut + $barre]], $p->accent);
        $this->forme([[$d - $tuile * 0.16, $haut - $debord], [$d - $tuile, $haut - $debord], [$d - $tuile, $haut + $barre + $debord], [$d, $haut + $barre]], $p->accent);
        $cy = $haut + $barre / 2;
        $this->logoEquipe($rencontre->equipeDomicile, $g + $tuile * 0.54, $cy, $barre * 0.84);
        $this->logoEquipe($rencontre->equipeExterieur, $d - $tuile * 0.54, $cy, $barre * 0.84);

        $score = $rencontre->score() !== null ? $rencontre->score_domicile.' – '.$rencontre->score_exterieur : 'VS';
        $demi = $score === 'VS' ? 42 : 58;
        $bloc = $this->modele->est_clair ? $p->sombre : $p->fond;
        $this->forme([[$cx - $demi + 5, $haut + 4], [$cx + $demi - 5, $haut + 4], [$cx + $demi, $haut + $barre - 4], [$cx - $demi, $haut + $barre - 4]], $bloc);
        $this->ligne($score, min(30, $barre * 0.46), 14, 800, Gd::BLANC, $cx, $cy + min(30, $barre * 0.46) * 0.47, $demi * 2 - 16, 'c');

        $place = $cx - $demi - $g - $tuile - 36;
        $taille = min(25, $barre * 0.4);
        $this->ligne(mb_strtoupper($rencontre->equipeDomicile?->nom ?? 'À déterminer'), $taille, 14, 800, $p->encreBarre, $cx - $demi - 18, $cy + $taille * 0.47, $place, 'd');
        $this->ligne(mb_strtoupper($rencontre->equipeExterieur?->nom ?? 'À déterminer'), $taille, 14, 800, $p->encreBarre, $cx + $demi + 18, $cy + $taille * 0.47, $place);
    }

    private function poules(float $haut, float $bas): void
    {
        $poules = Contenu::poules($this->affiche);

        if ($poules->count() === 1) {
            $this->affiche->type === TypeAffiche::Classement ? $this->classement($poules->first(), $haut, $bas) : $this->composition($poules->first(), $haut, $bas);

            return;
        }

        // Plusieurs poules : deux colonnes égales, séparées par la même gouttière.
        $gouttiere = 36;
        $largeur = (self::L - 2 * self::MARGE - $gouttiere) / 2;
        $rangs = (int) ceil($poules->count() / 2);
        $equipes = max(1, $poules->max(fn (Poule $poule): int => $poule->equipes->count()));
        $titre = $this->h < 1200 ? 34 : 44;
        $espace = 26;
        $pas = min(76, (($bas - $haut - ($rangs - 1) * $espace) / $rangs - $titre) / $equipes);
        $bloc = $titre + $pas * $equipes;
        $y = $haut + max(0, ($bas - $haut - $rangs * $bloc - ($rangs - 1) * $espace) / 2);

        foreach ($poules->values() as $i => $poule) {
            $x = self::MARGE + ($i % 2) * ($largeur + $gouttiere);
            // Une poule seule sur le dernier rang se place au milieu.
            $x = $i === $poules->count() - 1 && $i % 2 === 0 ? self::L / 2 - $largeur / 2 : $x;
            $this->petitePoule($poule, $x, $y + intdiv($i, 2) * ($bloc + $espace), $largeur, $titre, $pas);
        }
    }

    private function petitePoule(Poule $poule, float $x, float $y, float $largeur, float $titre, float $pas): void
    {
        $p = $this->palette;
        $avecPoints = $this->affiche->type === TypeAffiche::Classement;
        $colonnes = $avecPoints ? ['joues' => ['J', 128], 'difference_buts' => ['Diff', 78], 'points' => ['Pts', 28]] : [];
        $this->ligne(mb_strtoupper($poule->nom), min(26, $titre * 0.62), 14, 800, $p->accent, $x + 6, $y + $titre - 14, $avecPoints ? $largeur - 170 : $largeur - 12);

        foreach ($colonnes as [$libelle, $droite]) {
            $this->texte($libelle, 15, 700, $p->encre, $x + $largeur - $droite, $y + $titre - 14, 'c', 0.85);
        }

        foreach ($this->lignes($poule) as $i => $ligne) {
            $haut = $y + $titre + $i * $pas;
            $barre = $pas * 0.86;
            $cy = $haut + $barre / 2;
            $taille = min(21, $barre * 0.36);
            $this->rect($x, $haut, $largeur, $barre, $p->barre, 12);
            $this->rect($x, $haut, $barre, $barre, $p->accent, 12);
            $this->logoEquipe($ligne['equipe'], $x + $barre / 2, $cy, $barre * 0.76);
            $this->ligne(mb_strtoupper($ligne['equipe']->nom), $taille, 12, 800, $p->encreBarre, $x + $barre + 14, $cy + $taille * 0.47, $largeur - $barre - ($avecPoints ? 176 : 28));

            foreach ($colonnes as $cle => [, $droite]) {
                $this->texte($this->nombre($cle, $ligne[$cle]), $taille, $cle === 'points' ? 800 : 700, $p->encreBarre, $x + $largeur - $droite, $cy + $taille * 0.47, 'c');
            }
        }
    }

    /**
     * Composition d'une poule : une grande bande par équipe.
     */
    private function composition(Poule $poule, float $haut, float $bas): void
    {
        $equipes = $poule->equipes;
        $largeur = 700;
        $x = (self::L - $largeur) / 2;
        $pas = min(136, ($bas - $haut) / max(1, $equipes->count()));
        $y = $haut + ($bas - $haut - $pas * $equipes->count()) / 2;

        foreach ($equipes as $equipe) {
            $barre = $pas * 0.78;
            $this->rect($x, $y, $largeur, $barre, $this->palette->barre);
            $this->rect($x, $y, $barre * 1.1, $barre, $this->palette->accent);
            $this->logoEquipe($equipe, $x + $barre * 0.55, $y + $barre / 2, $barre * 0.8);
            $taille = min(38, $barre * 0.4);
            $this->ligne(mb_strtoupper($equipe->nom), $taille, 18, 800, $this->palette->encreBarre, $x + $barre * 1.1 + 28, $y + $barre / 2 + $taille * 0.47, $largeur - $barre * 1.1 - 56);
            $y += $pas;
        }
    }

    /**
     * Classement détaillé d'une poule.
     */
    private function classement(Poule $poule, float $haut, float $bas): void
    {
        $p = $this->palette;
        $lignes = $this->lignes($poule);
        $colonnes = ['joues' => ['J', 560], 'victoires' => ['G', 636], 'nuls' => ['N', 712], 'defaites' => ['P', 788], 'difference_buts' => ['Diff', 864], 'points' => ['Pts', 943]];
        $pas = min(122, ($bas - $haut - 40) / max(1, count($lignes)));
        $y = $haut + max(0, ($bas - $haut - 40 - $pas * count($lignes)) / 2);

        foreach ($colonnes as [$libelle, $x]) {
            $this->texte($libelle, 20, 700, $p->encre, $x, $y + 22, 'c', 0.9);
        }

        $y += 40;

        foreach ($lignes as $ligne) {
            $barre = $pas * 0.74;
            $cy = $y + $barre / 2;
            $this->rect(self::MARGE, $y, 900, $barre, $p->barre, 14);
            $this->rect(self::MARGE, $y, $barre, $barre, $p->accent, 14);
            $this->logoEquipe($ligne['equipe'], self::MARGE + $barre / 2, $cy, $barre * 0.78);
            $this->rect(896, $y, 94, $barre, $p->accent, 14);
            $taille = min(27, $barre * 0.36);
            $this->ligne(mb_strtoupper($ligne['equipe']->nom), $taille, 14, 800, $p->encreBarre, self::MARGE + $barre + 22, $cy + $taille * 0.47, 510 - self::MARGE - $barre);

            foreach ($colonnes as $cle => [, $x]) {
                $this->texte($this->nombre($cle, $ligne[$cle]), $cle === 'points' ? $taille * 1.15 : $taille, $cle === 'points' ? 800 : 700, $cle === 'points' ? $p->sur($p->accent) : $p->encreBarre, $x, $cy + $taille * 0.5, 'c');
            }

            $y += $pas;
        }
    }

    private function nombre(string $cle, int $valeur): string
    {
        return $cle === 'difference_buts' && $valeur > 0 ? '+'.$valeur : (string) $valeur;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lignes(Poule $poule): array
    {
        return $this->affiche->type === TypeAffiche::Classement ? Classement::dePoule($poule) : $poule->equipes->map(fn (Equipe $equipe): array => ['equipe' => $equipe])->values()->all();
    }

    /**
     * Tableau final en deux moitiés qui se rejoignent au centre. Une case vide attend son vainqueur.
     */
    private function tableau(float $haut, float $bas): void
    {
        $tours = Contenu::tableau($this->affiche->tournoi);
        $matchs = $tours[0];
        $niveaux = (int) log(count($matchs), 2);
        $feuille = 368 - $niveaux * 70;
        $pas = min(150, ($bas - $haut) / count($matchs));
        $depart = $haut + ($bas - $haut - $pas * count($matchs)) / 2;
        $p = $this->palette;
        $trait = Gd::c($this->im, $p->encre, 0.75);
        imagesetthickness($this->im, $this->u(2.5));

        foreach ([0, 1] as $cote) {
            $moitie = array_slice($matchs, $cote * intdiv(count($matchs), 2), intdiv(count($matchs), 2));
            $miroir = fn (float $x): float => $cote === 0 ? $x : self::L - $x;
            /** @var list<array{0: float, 1: ?Equipe}> $places */
            $places = [];

            foreach ($moitie as $match) {
                foreach (['equipeDomicile', 'equipeExterieur'] as $camp) {
                    $places[] = [$depart + (count($places) + 0.5) * $pas, $match?->{$camp}];
                }
            }

            $bord = self::MARGE + $feuille;

            for ($niveau = 0; $niveau < $niveaux; $niveau++) {
                $suivantes = [];
                $x = self::MARGE + $feuille + 12 + $niveau * 70;
                $rang = $tours[$niveau] ?? [];
                $debut = $cote * intdiv(count($matchs) >> $niveau, 2);

                foreach (array_chunk($places, 2) as $i => [$a, $b]) {
                    $cy = ($a[0] + $b[0]) / 2;
                    $axe = $x + 29;

                    foreach ([$a, $b] as [$y]) {
                        imageline($this->im, $this->u($miroir($bord)), $this->u($y), $this->u($miroir($axe)), $this->u($y), $trait);
                        imageline($this->im, $this->u($miroir($axe)), $this->u($y), $this->u($miroir($axe)), $this->u($cy), $trait);
                    }

                    $match = $rang[$debut + $i] ?? null;
                    $vainqueur = $match?->vainqueurId();
                    $suivantes[] = [$cy, $vainqueur ? ($match->equipe_domicile_id === $vainqueur ? $match->equipeDomicile : $match->equipeExterieur) : null];
                }

                $this->placesDuTableau($niveau === 0 ? $places : [], $miroir, $feuille, $pas);

                foreach ($suivantes as [$cy, $equipe]) {
                    $gauche = $cote === 0 ? $x : self::L - $x - 58;
                    $this->rect($gauche, $cy - 29, 58, 58, $equipe ? $p->accent : $p->barre, 12);
                    $equipe ? $this->logoEquipe($equipe, $gauche + 29, $cy, 46) : null;
                }

                $places = $suivantes;
                $bord = $x + 58;
            }

            // Trait vers la finale.
            imageline($this->im, $this->u($miroir($bord)), $this->u($places[0][0]), $this->u($miroir(self::L / 2 - 62)), $this->u($places[0][0]), $trait);
        }

        imagesetthickness($this->im, 1);
        $this->finale($tours, $depart + $pas * count($matchs) / 2);
    }

    /**
     * @param  list<array{0: float, 1: ?Equipe}>  $places
     */
    private function placesDuTableau(array $places, callable $miroir, float $feuille, float $pas): void
    {
        $p = $this->palette;
        $h = min(74, $pas * 0.74);

        foreach ($places as [$cy, $equipe]) {
            $gauche = min($miroir(self::MARGE), $miroir(self::MARGE + $feuille));
            $this->rect($gauche, $cy - $h / 2, $feuille, $h, $p->barre, 12);
            $d = min($h * 0.76, $feuille * 0.28);
            $this->logoEquipe($equipe, $gauche + 8 + $d / 2, $cy, $d);
            $place = $feuille - $d - 24;
            $taille = $feuille > 180 ? 18 : 13;
            $lignes = Gd::lignes(mb_strtoupper($equipe?->nom ?? 'À déterminer'), $this->u($taille), 800, $this->u($place), 2);

            foreach ($lignes as $i => $texte) {
                $this->ligne($texte, $taille, 9, 800, $p->encreBarre, $gauche + $d + 16, $cy + $taille * 0.47 + ($i - (count($lignes) - 1) / 2) * $taille * 1.4, $place);
            }
        }
    }

    /**
     * @param  list<list<?Rencontre>>  $tours
     */
    private function finale(array $tours, float $cy): void
    {
        $finale = $tours[(int) log(count($tours[0]), 2)][0] ?? null;
        $champion = $this->affiche->tournoi->champion;
        $p = $this->palette;
        $this->rect(self::L / 2 - 62, $cy - 62, 124, 124, $p->accent, 22);

        if ($champion) {
            $this->logoEquipe($champion, self::L / 2, $cy, 102);
        } else {
            $this->texte('FINALE', 24, 800, $p->sur($p->accent), self::L / 2, $cy + 11, 'c');
        }

        $this->ligne($champion ? 'CHAMPION' : mb_strtoupper((string) $finale?->date_heure?->translatedFormat('j F')), 22, 12, 800, $p->accent, self::L / 2, $cy + 98, 210, 'c');

        if ($champion) {
            foreach (Gd::lignes(mb_strtoupper($champion->nom), $this->u(20), 800, $this->u(200), 2) as $i => $texte) {
                $this->ligne($texte, 20, 12, 800, $p->encre, self::L / 2, $cy + 130 + $i * 28, 200, 'c');
            }
        }
    }

    private function partenaires(float $haut, float $bas): void
    {
        $nombre = $this->partenaires->count();
        $parRang = $nombre <= 4 ? min(2, $nombre) : ($nombre <= 12 ? 3 : 4);
        $rangs = (int) ceil($nombre / $parRang);
        $hRang = min(250, ($bas - $haut) / $rangs);
        $this->logosPartenaires(self::MARGE - 10, $haut + ($bas - $haut - $rangs * $hRang) / 2, 920, $hRang, $parRang, cartes: true);
    }
}
