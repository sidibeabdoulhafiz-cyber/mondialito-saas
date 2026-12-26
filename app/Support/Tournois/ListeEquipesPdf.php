<?php

namespace App\Support\Tournois;

use App\Enums\StatutEquipe;
use App\Enums\StatutLicence;
use App\Models\Equipe;
use App\Models\Licence;
use App\Models\Tournoi;
use App\Support\Filigrane;
use App\Support\Gd;
use App\Support\PdfImages;
use GdImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Liste des équipes inscrites à un tournoi (reprise de Mondialito Sports : ListeEquipesPdf), en PDF A4 fond blanc,
 * plusieurs pages si besoin. Aucune donnée privée : ni téléphone, ni e-mail, ni nom de président, ni date de naissance.
 */
final class ListeEquipesPdf
{
    private const L = 1654;

    private const H = 2339;

    private const M = 90;

    private const NAVY = [0, 10, 103];

    private const GRIS = [95, 102, 125];

    private const TRAIT = [190, 196, 214];

    private const LIGNE = 64;

    /**
     * Équipes inscrites puis à valider, dans l'ordre alphabétique.
     *
     * @return Collection<int, array{n: int, nom: string, ville: string, statut: string, inscrite: bool, poule: string, joueurs: int, licences: int}>
     */
    public function lignes(Tournoi $tournoi): Collection
    {
        $licences = Licence::query()->where('tournoi_id', $tournoi->id)->where('statut', StatutLicence::Active)
            ->selectRaw('equipe_id, count(*) n')->groupBy('equipe_id')->pluck('n', 'equipe_id');

        return Equipe::query()->with('poule')->withCount(['joueurs' => fn ($query) => $query->actifs()])
            ->where('tournoi_id', $tournoi->id)
            ->whereIn('statut', [StatutEquipe::Inscrite, StatutEquipe::EnAttente])
            ->orderByRaw('case statut when ? then 0 else 1 end', [StatutEquipe::Inscrite->value])->orderBy('nom')->get()
            ->values()->map(fn (Equipe $equipe, int $i): array => [
                'n' => $i + 1,
                'nom' => $equipe->nom,
                'ville' => (string) $equipe->ville,
                'statut' => $equipe->statut->getLabel(),
                'inscrite' => $equipe->statut === StatutEquipe::Inscrite,
                'poule' => $equipe->poule?->nom ?? '',
                'joueurs' => (int) $equipe->joueurs_count,
                'licences' => (int) ($licences[$equipe->id] ?? 0),
            ]);
    }

    public function pdf(Tournoi $tournoi): ?string
    {
        if (! Gd::disponible()) {
            return null;
        }

        $lignes = $this->lignes($tournoi);
        $parPage = (int) floor((self::H - 420 - 140) / self::LIGNE);
        $paquets = $lignes->chunk(max(1, $parPage))->values();

        if ($paquets->isEmpty()) {
            $paquets = collect([collect()]);
        }

        $pages = [];

        foreach ($paquets as $i => $paquet) {
            $im = $this->page($tournoi, $paquet, $i + 1, $paquets->count(), $lignes);
            $pages[] = Gd::jpeg($im, 92);
            unset($im);   // une page en mémoire à la fois
        }

        return PdfImages::depuisJpegs($pages, titre: 'Équipes inscrites - '.$tournoi->nom);
    }

    public function nomFichier(Tournoi $tournoi): string
    {
        return 'equipes-inscrites-'.Str::slug($tournoi->nom);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $paquet
     * @param  Collection<int, array<string, mixed>>  $toutes
     */
    private function page(Tournoi $tournoi, Collection $paquet, int $numero, int $total, Collection $toutes): GdImage
    {
        $im = imagecreatetruecolor(self::L, self::H);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagealphablending($im, true);

        // Le nom de l'organisation tient lieu de logo, en attendant la charte graphique.
        $organisation = (string) $tournoi->organisation?->nom;
        Gd::texte($im, $organisation, Gd::ajuster($organisation, 700, 34, 18, 800), 800, self::NAVY, self::M, 126);
        Gd::texte($im, 'ÉQUIPES INSCRITES', 40, 800, self::NAVY, self::L - self::M, 112, 'd');
        imagefilledrectangle($im, self::M, 172, self::L - self::M, 176, Gd::c($im, self::NAVY));
        Gd::texte($im, $tournoi->nom, Gd::ajuster($tournoi->nom, self::L - 2 * self::M, 30, 18, 800), 800, self::NAVY, self::M, 226);

        $inscrites = $toutes->where('inscrite', true)->count();
        $resume = $toutes->count().' équipe(s) : '.$inscrites.' inscrite(s), '.($toutes->count() - $inscrites).' à valider'
            .($tournoi->date_debut ? ' · du '.$tournoi->date_debut->translatedFormat('j F').($tournoi->date_fin ? ' au '.$tournoi->date_fin->translatedFormat('j F Y') : '') : '')
            .($tournoi->lieu ? ' · '.$tournoi->lieu : '');
        Gd::texte($im, $resume, Gd::ajuster($resume, self::L - 2 * self::M, 20, 14, 500), 500, [20, 24, 40], self::M, 266);

        $colonnes = [['N°', 0.06], ['Équipe', 0.32], ['Ville', 0.18], ['Statut', 0.13], ['Poule', 0.13], ['Joueurs', 0.08], ['Licences', 0.1]];
        $largeur = self::L - 2 * self::M;
        $y = 320;
        imagefilledrectangle($im, self::M, $y, self::M + $largeur, $y + 50, Gd::c($im, [235, 238, 247]));
        $xs = [];
        $x = self::M;

        foreach ($colonnes as [$titre, $part]) {
            $xs[] = [$x, (int) ($largeur * $part)];
            Gd::texte($im, mb_strtoupper($titre), 15, 800, self::GRIS, $x + 12, $y + 33);
            $x += (int) ($largeur * $part);
        }

        $y += 50;

        foreach ($paquet->values() as $k => $ligne) {
            if ($k % 2 === 1) {
                imagefilledrectangle($im, self::M, $y, self::M + $largeur, $y + self::LIGNE, Gd::c($im, [248, 249, 253]));
            }

            $valeurs = [(string) $ligne['n'], $ligne['nom'], $ligne['ville'], $ligne['statut'], $ligne['poule'], (string) $ligne['joueurs'], (string) $ligne['licences']];

            foreach ($valeurs as $c => $valeur) {
                [$cx, $cl] = $xs[$c];
                $graisse = $c === 1 ? 700 : 500;
                $taille = $c === 1 ? Gd::ajuster($valeur, $cl - 24, 21, 15, 700) : 18;
                $couleur = $c === 3 && ! $ligne['inscrite'] ? [180, 83, 9] : [20, 24, 40];
                Gd::texte($im, Gd::lignes($valeur, $taille, $graisse, $cl - 24, 1)[0] ?? '', $taille, $graisse, $couleur, $cx + 12, $y + 41);
            }

            imageline($im, self::M, $y + self::LIGNE, self::M + $largeur, $y + self::LIGNE, Gd::c($im, self::TRAIT));
            $y += self::LIGNE;
        }

        if ($paquet->isEmpty()) {
            Gd::texte($im, 'Aucune équipe inscrite pour l’instant.', 22, 500, self::GRIS, self::M + 12, $y + 60);
        }

        imageline($im, self::M, self::H - 80, self::L - self::M, self::H - 80, Gd::c($im, self::TRAIT));
        Gd::texte($im, $organisation.' · liste générée le '.now()->translatedFormat('j F Y à H\hi'), 15, 500, self::GRIS, self::M, self::H - 48);
        Gd::texte($im, 'Page '.$numero.' / '.$total, 15, 600, self::GRIS, self::L - self::M, self::H - 48, 'd');
        Filigrane::surImage($im, $tournoi->organisation, 15, self::GRIS, (int) (self::L / 2), self::H - 22, 'c');

        return $im;
    }
}
