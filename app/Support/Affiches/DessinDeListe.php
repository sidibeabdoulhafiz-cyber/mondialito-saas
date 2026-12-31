<?php

namespace App\Support\Affiches;

use App\Enums\TypeAffiche;
use App\Models\Equipe;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Support\Gd;

/**
 * Affiches en liste, centrées et dans les marges : résultats d'un tour, programme des matchs, poules, classements, tableau final, partenaires.
 Chaque mise en page garde ces
 * calculs et change le dessin de l'en-tête, des bandes et des lignes.
 */
class DessinDeListe extends Dessin
{
    protected function corps(): void
    {
        [$haut, $bas] = $this->cadre($this->pied());

        match ($this->affiche->type) {
            TypeAffiche::Programme, TypeAffiche::Tour => $this->programme($haut, $bas),
            TypeAffiche::Tableau => $this->tableau($haut, $bas),
            TypeAffiche::Partenaires => $this->partenaires($haut, $bas),
            default => $this->poules($haut, $bas),
        };
    }

    /**
     * Dessine l'en-tête et ce qui entoure les lignes. Renvoie le haut et le bas laissés aux lignes.
     *
     * @return array{0: float, 1: float}
     */
    protected function cadre(float $bas): array
    {
        return [$this->entete() + 30, $bas];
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
    protected function titres(): array
    {
        $poule = $this->affiche->poule?->nom;
        $jour = $this->affiche->jour ? ucfirst($this->affiche->jour->translatedFormat('l j F Y')) : null;
        [$titre, $sousTitre] = match ($this->affiche->type) {
            TypeAffiche::Programme => ['Programme', $jour],
            TypeAffiche::Tour => [Contenu::tour($this->affiche)['nom'] ?? 'Résultats', 'Tous les résultats'],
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
        $rencontres = $this->affiche->type === TypeAffiche::Tour ? (Contenu::tour($this->affiche)['matchs'] ?? collect()) : Contenu::programme($this->affiche);
        $tient = max(1, (int) floor(($bas - $haut) / 80));
        $restent = $rencontres->count() - $tient;

        if ($restent > 0) {
            $bas -= 44;
            $tient = max(1, (int) floor(($bas - $haut) / 80));
            $restent = $rencontres->count() - $tient;
            $this->texte('Et '.$restent.' autre'.($restent > 1 ? 's' : '').' match'.($restent > 1 ? 's' : '').' : '.($this->affiche->type === TypeAffiche::Tour ? 'tous les scores' : 'programme complet').' sur notre site', 20, 700, $this->palette->encre, self::L / 2, $bas + 34, 'c');
        }

        $rencontres = $rencontres->take($tient)->values();
        $pas = min($this->hauteurDeBande(), ($bas - $haut) / max(1, $rencontres->count()));
        $y = $haut + ($bas - $haut - $pas * $rencontres->count()) / 2;

        foreach ($rencontres as $rencontre) {
            $this->bandeMatch($rencontre, $y, $pas);
            $y += $pas;
        }
    }

    /**
     * Hauteur d'une bande de match quand la place ne manque pas.
     */
    protected function hauteurDeBande(): float
    {
        return 146;
    }

    /**
     * Ce qui se dit au-dessus d'un match : l'heure et le terrain, ou la poule et les tirs au but une fois le tour joué.
     */
    protected function precision(Rencontre $rencontre): string
    {
        return mb_strtoupper(collect($this->affiche->type === TypeAffiche::Tour
            ? [$rencontre->estDePoule() || $rencontre->est_petite_finale ? $rencontre->libellePhase() : null, $rencontre->texteForfait(), $rencontre->tab_domicile !== null ? 'Tirs au but '.$rencontre->tab_domicile.' – '.$rencontre->tab_exterieur : null]
            : [$rencontre->date_heure?->format('H\Hi'), $rencontre->terrain])->filter()->implode(' · '));
    }

    /**
     * Les deux camps d'une bande : équipe, nom, buts et si elle a perdu.
     *
     * @return list<array{0: ?Equipe, 1: string, 2: ?string, 3: bool}>
     */
    protected function duel(Rencontre $rencontre): array
    {
        $joue = $rencontre->score() !== null;
        $perdant = $rencontre->perdantId();

        return [
            [$rencontre->equipeDomicile, mb_strtoupper($rencontre->equipeDomicile?->nom ?? 'À déterminer'), $joue ? (string) $rencontre->score_domicile : null, $perdant !== null && $perdant === (int) $rencontre->equipe_domicile_id],
            [$rencontre->equipeExterieur, mb_strtoupper($rencontre->equipeExterieur?->nom ?? 'À déterminer'), $joue ? (string) $rencontre->score_exterieur : null, $perdant !== null && $perdant === (int) $rencontre->equipe_exterieur_id],
        ];
    }

    /**
     * Même taille pour les deux noms d'une bande : la plus grande qui tient des deux côtés.
     */
    protected function tailleDesNoms(Rencontre $rencontre, float $max, float $largeur): float
    {
        return min(array_map(fn (array $camp): float => Gd::ajuster($camp[1], $this->u($largeur), $this->u($max), $this->u(min($max, 15)), 800) * self::L / imagesx($this->im), $this->duel($rencontre)));
    }

    protected function bandeMatch(Rencontre $rencontre, float $y, float $pas): void
    {
        $p = $this->palette;
        [$g, $d, $cx] = [$this->g, $this->d, self::L / 2];
        $onglet = $pas * 0.29;
        $barre = $pas * 0.52;
        $haut = $y + $onglet;
        $quand = $this->precision($rencontre);

        if ($quand !== '') {
            $this->forme([[$cx - 178, $y], [$cx + 178, $y], [$cx + 192, $haut], [$cx - 192, $haut]], $p->accent);
            $this->ligne($quand, $onglet * 0.62, 11, 800, $p->sur($p->accent), $cx, $y + $onglet * 0.8, 330, 'c');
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
        $bloc = $this->estClaire() ? $p->sombre : $p->fond;
        $this->forme([[$cx - $demi + 5, $haut + 4], [$cx + $demi - 5, $haut + 4], [$cx + $demi, $haut + $barre - 4], [$cx - $demi, $haut + $barre - 4]], $bloc);
        $this->ligne($score, min(30, $barre * 0.46), 14, 800, Gd::BLANC, $cx, $cy + min(30, $barre * 0.46) * 0.47, $demi * 2 - 16, 'c');

        $place = $cx - $demi - $g - $tuile - 36;
        $taille = min(25, $barre * 0.4);
        $this->ligne(mb_strtoupper($rencontre->equipeDomicile?->nom ?? 'À déterminer'), $taille, 14, 800, $p->encreBarre, $cx - $demi - 18, $cy + $taille * 0.47, $place, 'd');
        $this->ligne(mb_strtoupper($rencontre->equipeExterieur?->nom ?? 'À déterminer'), $taille, 14, 800, $p->encreBarre, $cx + $demi + 18, $cy + $taille * 0.47, $place);
    }

    /**
     * Fond d'une ligne d'équipe ; $rang commence à 0.
     */
    protected function fondDeLigne(float $x, float $y, float $l, float $h, int $rang): void
    {
        $this->rect($x, $y, $l, $h, $this->palette->barre, 12);
    }

    /**
     * Case derrière l'écusson.
     */
    protected function caseLogo(float $x, float $y, float $cote): void
    {
        $this->rect($x, $y, $cote, $cote, $this->palette->accent, 12);
    }

    /**
     * Case des points, en bout de ligne.
     */
    protected function casePoints(float $x, float $y, float $l, float $h): void
    {
        $this->rect($x, $y, $l, $h, $this->palette->accent, 14);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    protected function encreDeLigne(): array
    {
        return $this->palette->encreBarre;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    protected function encreDesPoints(): array
    {
        return $this->palette->sur($this->palette->accent);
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
        $largeur = ($this->d - $this->g - $gouttiere) / 2;
        $rangs = (int) ceil($poules->count() / 2);
        $equipes = max(1, $poules->max(fn (Poule $poule): int => $poule->equipes->count()));
        $titre = $this->h < 1200 ? 34 : 44;
        $espace = 26;
        $pas = min(96, (($bas - $haut - ($rangs - 1) * $espace) / $rangs - $titre) / $equipes);
        $bloc = $titre + $pas * $equipes;
        $y = $haut + max(0, ($bas - $haut - $rangs * $bloc - ($rangs - 1) * $espace) / 2);

        foreach ($poules->values() as $i => $poule) {
            $x = $this->g + ($i % 2) * ($largeur + $gouttiere);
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
            $this->fondDeLigne($x, $haut, $largeur, $barre, $i);
            $this->caseLogo($x, $haut, $barre);
            $this->logoEquipe($ligne['equipe'], $x + $barre / 2, $cy, $barre * 0.76);
            $this->ligne(mb_strtoupper($ligne['equipe']->nom), $taille, 12, 800, $this->encreDeLigne(), $x + $barre + 14, $cy + $taille * 0.47, $largeur - $barre - ($avecPoints ? 176 : 28));

            foreach ($colonnes as $cle => [, $droite]) {
                $this->texte($this->nombre($cle, $ligne[$cle]), $taille, $cle === 'points' ? 800 : 700, $this->encreDeLigne(), $x + $largeur - $droite, $cy + $taille * 0.47, 'c');
            }
        }
    }

    /**
     * Composition d'une poule : une grande bande par équipe.
     */
    private function composition(Poule $poule, float $haut, float $bas): void
    {
        $equipes = $poule->equipes;
        $largeur = $this->d - $this->g;
        $x = $this->g;
        $pas = min(212, ($bas - $haut) / max(1, $equipes->count()));
        $y = $haut + ($bas - $haut - $pas * $equipes->count()) / 2;

        foreach ($equipes->values() as $rang => $equipe) {
            $barre = $pas * 0.84;
            $this->fondDeLigne($x, $y, $largeur, $barre, $rang);
            $this->caseLogo($x, $y, $barre);
            $this->logoEquipe($equipe, $x + $barre * 0.5, $y + $barre / 2, $barre * 0.8);
            $taille = min(54, $barre * 0.34);
            $this->ligne(mb_strtoupper($equipe->nom), $taille, 18, 800, $this->encreDeLigne(), $x + $barre * 1.1 + 28, $y + $barre / 2 + $taille * 0.47, $largeur - $barre * 1.1 - 56);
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
        $colonnes = ['joues' => ['J', $this->d - 430], 'victoires' => ['G', $this->d - 354], 'nuls' => ['N', $this->d - 278], 'defaites' => ['P', $this->d - 202], 'difference_buts' => ['Diff', $this->d - 126], 'points' => ['Pts', $this->d - 47]];
        $pas = min(146, ($bas - $haut - 40) / max(1, count($lignes)));
        $y = $haut + max(0, ($bas - $haut - 40 - $pas * count($lignes)) / 2);

        foreach ($colonnes as [$libelle, $x]) {
            $this->texte($libelle, 20, 700, $p->encre, $x, $y + 22, 'c', 0.9);
        }

        $y += 40;

        foreach ($lignes as $rang => $ligne) {
            $barre = $pas * 0.74;
            $cy = $y + $barre / 2;
            $this->fondDeLigne($this->g, $y, $this->d - $this->g, $barre, $rang);
            $this->caseLogo($this->g, $y, $barre);
            $this->logoEquipe($ligne['equipe'], $this->g + $barre / 2, $cy, $barre * 0.78);
            $this->casePoints($this->d - 94, $y, 94, $barre);
            $taille = min(30, $barre * 0.36);
            $this->ligne(mb_strtoupper($ligne['equipe']->nom), $taille, 14, 800, $this->encreDeLigne(), $this->g + $barre + 22, $cy + $taille * 0.47, $this->d - 480 - $this->g - $barre);

            foreach ($colonnes as $cle => [, $x]) {
                $this->texte($this->nombre($cle, $ligne[$cle]), $cle === 'points' ? $taille * 1.15 : $taille, $cle === 'points' ? 800 : 700, $cle === 'points' ? $this->encreDesPoints() : $this->encreDeLigne(), $x, $cy + $taille * 0.5, 'c');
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
        return $this->affiche->type === TypeAffiche::Classement ? Contenu::classement($this->affiche, $poule) : $poule->equipes->map(fn (Equipe $equipe): array => ['equipe' => $equipe])->values()->all();
    }

    /**
     * Tableau final en deux moitiés qui se rejoignent au centre. Une case vide attend son vainqueur.
     */
    private function tableau(float $haut, float $bas): void
    {
        $tours = Contenu::tableau($this->affiche);
        $matchs = $tours[0];
        $niveaux = (int) log(count($matchs), 2);
        $feuille = 458 - $this->g - $niveaux * 70;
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

            $bord = $this->g + $feuille;

            for ($niveau = 0; $niveau < $niveaux; $niveau++) {
                $suivantes = [];
                $x = $this->g + $feuille + 12 + $niveau * 70;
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
            $gauche = min($miroir($this->g), $miroir($this->g + $feuille));
            $this->fondDeLigne($gauche, $cy - $h / 2, $feuille, $h, 0);
            $d = min($h * 0.76, $feuille * 0.28);
            $this->logoEquipe($equipe, $gauche + 8 + $d / 2, $cy, $d);
            $place = $feuille - $d - 24;
            $taille = $feuille > 180 ? 18 : 13;
            $lignes = Gd::lignes(mb_strtoupper($equipe?->nom ?? 'À déterminer'), $this->u($taille), 800, $this->u($place), 2);

            foreach ($lignes as $i => $texte) {
                $this->ligne($texte, $taille, 9, 800, $this->encreDeLigne(), $gauche + $d + 16, $cy + $taille * 0.47 + ($i - (count($lignes) - 1) / 2) * $taille * 1.4, $place);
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
        $this->logosPartenaires($this->g - 10, $haut + ($bas - $haut - $rangs * $hRang) / 2, $this->d - $this->g + 20, $hRang, $parRang, cartes: true);
    }
}
