<?php

namespace App\Support;

use App\Enums\Fonction;
use App\Filament\Equipe\Pages\MonEspace;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\Vote;

/**
 * Menu des pages publiques : barre du haut sur ordinateur, onglets en bas du téléphone. Le site ne sert qu'aux tournois :
 * sur la page d'un tournoi, le menu est celui de ce tournoi ; ailleurs, celui de l'organisateur.
 * Une page sans contenu ou hors forfait n'est pas proposée.
 */
final readonly class MenuPublic
{
    /** Places de la barre du téléphone, avant « Plus ». */
    private const ONGLETS = 4;

    /** Rangées dans « Plus » et en bas de page, pas dans la barre du haut. */
    private const EN_BAS = ['Guide', 'Contact'];

    /**
     * @param  list<array{nom: string, lien: string}>  $liens
     */
    private function __construct(public array $liens, public string $compte) {}

    public static function pour(Organisation $organisation, ?Tournoi $tournoi = null): self
    {
        $liens = array_filter([...($tournoi ? self::duTournoi($organisation, $tournoi) : self::deLOrganisateur($organisation)), 'Guide' => '/guide', 'Contact' => '/contact']);

        return new self(array_map(fn (string $nom, string $lien): array => ['nom' => $nom, 'lien' => $lien], array_keys($liens), $liens),
            MonEspace::getUrl(panel: 'equipe', tenant: $organisation));
    }

    /**
     * @return array<string, ?string>
     */
    private static function deLOrganisateur(Organisation $organisation): array
    {
        $palmares = $organisation->aLaFonction(Fonction::Palmares);

        return [
            'Tournois' => '/',
            'Billetterie' => $organisation->aLaFonction(Fonction::Billetterie) && OffreBillet::query()->enVente()->exists() ? '/billets' : null,
            'Votes' => $organisation->aLaFonction(Fonction::VotesGratuits) && Vote::query()->publies()->exists() ? '/votes' : null,
            'Actualités' => Actualites::ouvertes($organisation) ? '/actualites' : null,
            'Palmarès' => $palmares ? '/palmares' : null,
            'Historique' => $palmares ? '/historique' : null,
            'Statistiques' => $palmares ? '/statistiques' : null,
        ];
    }

    /**
     * @return array<string, ?string>
     */
    private static function duTournoi(Organisation $organisation, Tournoi $tournoi): array
    {
        $page = '/tournois/'.$tournoi->slug;

        return [
            'Tournoi' => $page,
            'Matchs' => $tournoi->rencontres()->dePoule()->exists() ? $page.'#matchs'
                : ($tournoi->rencontres()->publies()->whereNull('poule_id')->exists() ? $page.'#tableau' : null),
            'Classement' => $tournoi->tirageFait() && $tournoi->poules()->exists() ? $page.'#poules' : null,
            'Statistiques' => $organisation->aLaFonction(Fonction::Classements) ? $page.'/statistiques' : null,
            'Billetterie' => $organisation->aLaFonction(Fonction::Billetterie) && OffreBillet::query()->enVente()->where('tournoi_id', $tournoi->id)->exists() ? $page.'#billetterie' : null,
            'Votes' => $organisation->aLaFonction(Fonction::VotesGratuits) && Vote::query()->publies()->where('tournoi_id', $tournoi->id)->exists() ? $page.'#votes' : null,
            'Règles' => $page.'/comment-se-joue',
            'Tous les tournois' => '/',
        ];
    }

    /**
     * Barre du haut.
     *
     * @return list<array{nom: string, lien: string}>
     */
    public function barre(): array
    {
        return array_values(array_filter($this->liens, fn (array $lien): bool => ! in_array($lien['nom'], self::EN_BAS, true)));
    }

    /**
     * Onglets du téléphone.
     *
     * @return list<array{nom: string, lien: string}>
     */
    public function onglets(): array
    {
        return array_slice($this->liens, 0, self::ONGLETS);
    }

    /**
     * Rangés dans « Plus ».
     *
     * @return list<array{nom: string, lien: string}>
     */
    public function suite(): array
    {
        return array_slice($this->liens, self::ONGLETS);
    }

    /**
     * La page ouverte est celle du lien. Un lien vers une partie de page n'est jamais « ouvert ».
     */
    public static function estOuvert(string $lien): bool
    {
        if (str_contains($lien, '#')) {
            return false;
        }

        $chemin = trim($lien, '/');

        return $chemin === '' ? request()->path() === '/' : request()->is($chemin, ...(str_starts_with($chemin, 'tournois/') ? [] : [$chemin.'/*']));
    }
}
