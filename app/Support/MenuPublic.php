<?php

namespace App\Support;

use App\Enums\Fonction;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Pages\MonEspace;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\Vote;

/**
 * Menu des pages publiques (repris de Mondialito Sports) : barre du haut sur ordinateur, onglets en bas du téléphone.
 * Une page sans contenu ou hors forfait n'est pas proposée.
 */
final readonly class MenuPublic
{
    /** Places de la barre du téléphone, avant « Plus ». */
    private const ONGLETS = 4;

    /**
     * @param  list<array{nom: string, lien: string}>  $liens
     */
    private function __construct(public array $liens, public ?Tournoi $actif, public string $compte) {}

    public static function pour(Organisation $organisation): self
    {
        $palmares = $organisation->aLaFonction(Fonction::Palmares);
        $actif = Tournoi::actif();
        $liens = array_filter([
            'Accueil' => '/',
            'Actualités' => $organisation->aLaFonction(Fonction::PagePublique) ? '/actualites' : null,
            'Billetterie' => $organisation->aLaFonction(Fonction::Billetterie) && OffreBillet::query()->enVente()->exists() ? '/billets' : null,
            'Votes' => $organisation->aLaFonction(Fonction::VotesGratuits) && Vote::query()->publies()->exists() ? '/votes' : null,
            'Historique' => $palmares ? '/historique' : null,
            'Palmarès' => $palmares ? '/palmares' : null,
            'Statistiques' => $palmares ? '/statistiques' : null,
            'Guide' => '/guide',
            'Contact' => '/contact',
        ]);

        return new self(array_map(fn (string $nom, string $lien): array => ['nom' => $nom, 'lien' => $lien], array_keys($liens), $liens),
            $actif, MonEspace::getUrl(panel: 'equipe', tenant: $organisation));
    }

    /**
     * Onglets du téléphone : l'accueil, le tournoi actif, puis les pages suivantes.
     *
     * @return list<array{nom: string, lien: string, icone?: string}>
     */
    public function onglets(): array
    {
        $tournoi = $this->actif ? [['nom' => 'Tournoi', 'lien' => $this->lienActif(), 'icone' => 'Tournois']] : [];

        return array_slice([$this->liens[0], ...$tournoi, ...array_slice($this->liens, 1)], 0, self::ONGLETS);
    }

    /**
     * @return list<array{nom: string, lien: string}>
     */
    public function suite(): array
    {
        $places = array_column($this->onglets(), 'lien');

        return array_values(array_filter($this->liens, fn (array $lien): bool => ! in_array($lien['lien'], $places, true)));
    }

    public function lienActif(): ?string
    {
        return $this->actif ? '/tournois/'.$this->actif->slug : null;
    }

    public function enDirect(): bool
    {
        return $this->actif?->statut === StatutTournoi::EnCours;
    }

    /**
     * La page ouverte est celle du lien, ou une de ses sous-pages.
     */
    public static function estOuvert(string $lien): bool
    {
        $chemin = trim($lien, '/');

        return $chemin === '' ? request()->path() === '/' : request()->is($chemin, $chemin.'/*');
    }
}
