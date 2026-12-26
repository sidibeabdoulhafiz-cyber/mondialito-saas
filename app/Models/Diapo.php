<?php

namespace App\Models;

use App\Enums\StatutRencontre;
use App\Models\Concerns\ADesImages;
use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Diapositive d'un carrousel (reprise de Mondialito Sports) : celui de la page d'accueil (sans tournoi) ou celui d'un
 * tournoi, avec un match ou une annonce libre. Sans diapositive réglée, le carrousel se remplit tout seul.
 */
#[Fillable(['tournoi_id', 'rencontre_id', 'titre', 'sous_titre', 'image', 'lien', 'ordre', 'est_active'])]
class Diapo extends Model
{
    use ADesImages, AppartientAOrganisation;

    private const COLONNES_IMAGES = ['image'];

    private const AVEC = ['equipeDomicile', 'equipeExterieur', 'poule'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['est_active' => 'boolean', 'ordre' => 'integer'];
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * @return BelongsTo<Rencontre, $this>
     */
    public function rencontre(): BelongsTo
    {
        return $this->belongsTo(Rencontre::class);
    }

    /**
     * Page d'accueil : les diapositives réglées et les actualités « à la une », sinon les matchs en direct, puis les prochains
     * matchs de tous les tournois publics de l'organisation (8 au plus).
     *
     * @param  Collection<int, Actualite>  $aLaUne
     * @return Collection<int, array<string, mixed>>
     */
    public static function pourAccueil(Collection $aLaUne): Collection
    {
        $reglees = self::actives()->whereNull('tournoi_id')->get()->toBase()
            ->map(fn (self $diapo): array => self::contenu($diapo->titre ?? '', $diapo->sous_titre, $diapo->urlImage(), $diapo->lien, null))
            ->concat($aLaUne->map(fn (Actualite $actualite): array => self::contenu($actualite->titre, $actualite->extrait(), $actualite->urlImage(),
                '/actualites/'.$actualite->slug, $actualite->categorie ?: 'À la une', 'Lire l’article')))
            ->take(8)->values();

        if ($reglees->isNotEmpty()) {
            return $reglees;
        }

        $base = fn (): Builder => Rencontre::query()->publies()->with([...self::AVEC, 'tournoi'])->whereHas('tournoi', fn (Builder $query) => $query->publics())->reorder()->orderBy('date_heure');

        return $base()->where('statut', StatutRencontre::EnCours)->limit(4)->get()
            ->concat($base()->where('statut', StatutRencontre::Planifie)->where('date_heure', '>=', now()->startOfDay())->limit(4)->get())
            ->toBase()->map(fn (Rencontre $match): array => ['texte' => $match->tournoi->nom.' · '.$match->libellePhase()] + self::duMatch($match->tournoi, $match))->values();
    }

    /**
     * Page d'un tournoi : les diapositives réglées, sinon le match en direct, les derniers résultats et les prochains matchs.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function pourTournoi(Tournoi $tournoi): Collection
    {
        $reglees = self::actives()->where('tournoi_id', $tournoi->id)->with(['rencontre' => fn ($query) => $query->with(self::AVEC)])->get()
            // Un match d'un tableau en brouillon ne s'affiche pas, même choisi dans le carrousel.
            ->reject(fn (self $diapo): bool => $diapo->rencontre !== null && ! $diapo->rencontre->est_publie);

        if ($reglees->isNotEmpty()) {
            return $reglees->toBase()->take(8)->map(fn (self $diapo): array => self::duMatch($tournoi, $diapo->rencontre, $diapo))->values();
        }

        $base = fn (): Builder => Rencontre::query()->publies()->with(self::AVEC)->where('tournoi_id', $tournoi->id)->reorder();

        return $base()->where('statut', StatutRencontre::EnCours)->orderBy('date_heure')->limit(2)->get()
            ->concat($base()->where('statut', StatutRencontre::Termine)->orderByDesc('date_heure')->orderByDesc('id')->limit(3)->get())
            ->concat($base()->whereNotIn('statut', [StatutRencontre::EnCours, StatutRencontre::Termine])->where('date_heure', '>=', now()->startOfDay())->orderBy('date_heure')->limit(3)->get())
            ->toBase()->map(fn (Rencontre $match): array => self::duMatch($tournoi, $match))->values();
    }

    /**
     * @return Builder<self>
     */
    private static function actives(): Builder
    {
        return self::query()->where('est_active', true)->orderBy('ordre')->orderBy('id');
    }

    /**
     * Ce qui est saisi dans la diapositive l'emporte sur ce qui vient du match.
     *
     * @return array<string, mixed>
     */
    private static function duMatch(Tournoi $tournoi, ?Rencontre $match, ?self $diapo = null): array
    {
        $etiquette = match (true) {
            $match === null => 'À la une',
            $match->statut === StatutRencontre::EnCours => 'En direct',
            $match->statut === StatutRencontre::Termine => 'Résultat',
            $match->statut === StatutRencontre::Planifie => 'À venir',
            default => $match->statut->getLabel(),
        };

        return self::contenu($diapo?->titre ?: ($match ? '' : $tournoi->nom), $diapo?->sous_titre ?: $match?->libellePhase(),
            $diapo?->urlImage() ?? $tournoi->urlImage('photo_couverture'),
            $diapo?->lien ?: ($match ? '/tournois/'.$tournoi->slug.'/matchs/'.$match->ulid : null), $etiquette,
            $match ? ($match->statut === StatutRencontre::Termine ? 'Voir le résumé' : 'Voir le match') : 'En savoir plus', $match);
    }

    /**
     * @return array{titre: string, texte: ?string, image: ?string, lien: ?string, etiquette: ?string, bouton: string, match: ?Rencontre}
     */
    private static function contenu(string $titre, ?string $texte, ?string $image, ?string $lien, ?string $etiquette, string $bouton = 'En savoir plus', ?Rencontre $match = null): array
    {
        return ['titre' => $titre, 'texte' => $texte, 'image' => $image, 'lien' => $lien, 'etiquette' => $etiquette, 'bouton' => $bouton, 'match' => $match];
    }
}
