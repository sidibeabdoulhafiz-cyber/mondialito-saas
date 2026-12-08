<?php

namespace App\Models;

use App\Enums\ChoixRepechage;
use App\Enums\FormatTournoi;
use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Tournois\FormatDuTableau;
use Database\Factories\TournoiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable([
    'nom', 'slug', 'description', 'lieu', 'date_debut', 'date_fin', 'numero_edition',
    'format', 'max_equipes', 'equipes_par_poule', 'qualifies_par_poule', 'choix_repechage',
    'systeme_croisement', 'petite_finale',
    'montant_inscription', 'max_joueurs_equipe', 'licences_gratuites', 'prix_licence',
])]
class Tournoi extends Model
{
    /** @use HasFactory<TournoiFactory> */
    use AppartientAOrganisation, HasFactory, HasUlids;

    /**
     * Champs du format, figés dès l'ouverture des inscriptions.
     *
     * @var list<string>
     */
    public const CHAMPS_DU_FORMAT = [
        'format', 'max_equipes', 'equipes_par_poule', 'qualifies_par_poule',
        'choix_repechage', 'systeme_croisement', 'petite_finale',
    ];

    protected $table = 'tournois';

    /** @var array<string, mixed> */
    protected $attributes = [
        'statut' => 'brouillon',
    ];

    /**
     * Les adresses du back-office utilisent l'identifiant ULID, pas l'identifiant séquentiel.
     */
    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutTournoi::class,
            'format' => FormatTournoi::class,
            'choix_repechage' => ChoixRepechage::class,
            'systeme_croisement' => SystemeCroisement::class,
            'date_debut' => 'date',
            'date_fin' => 'date',
            'petite_finale' => 'boolean',
            'ouvert_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Tournoi $tournoi): void {
            $tournoi->empecherLaModificationDuFormatFige();
            $tournoi->attribuerUnSlugUnique();
        });
    }

    /**
     * Pages publiques : ni les brouillons ni les tournois annulés.
     *
     * @param  Builder<Tournoi>  $query
     */
    public function scopePublics(Builder $query): void
    {
        $query->whereNotIn('statut', [StatutTournoi::Brouillon->value, StatutTournoi::Annule->value]);
    }

    public function formatDuTableau(): FormatDuTableau
    {
        return FormatDuTableau::calculer(
            $this->format ?? FormatTournoi::PoulesEtPhaseFinale,
            $this->max_equipes,
            $this->equipes_par_poule,
            $this->qualifies_par_poule,
        );
    }

    /**
     * Ce qui empêche d'ouvrir les inscriptions ; liste vide si tout est prêt.
     *
     * @return list<string>
     */
    public function manquesPourOuvrir(): array
    {
        $format = $this->formatDuTableau();
        $manques = $format->erreurs;

        if ($this->date_debut === null) {
            $manques[] = 'Indiquez la date de début.';
        }

        if ($format->estValide() && $this->format?->aDesPoules()) {
            if ($this->systeme_croisement === null) {
                $manques[] = 'Choisissez le système de croisement après les poules.';
            }

            if ($format->demandeUnRepechage() && $this->choix_repechage === null) {
                $manques[] = 'Choisissez comment repêcher les équipes qui complètent le tableau.';
            }
        }

        return $manques;
    }

    /**
     * Fait avancer le tournoi dans son cycle de vie.
     *
     * @throws RegleTournoiEnfreinte
     */
    public function changerStatut(StatutTournoi $nouveau): void
    {
        if (! $this->statut->peutPasserA($nouveau)) {
            throw new RegleTournoiEnfreinte(sprintf(
                'Un tournoi « %s » ne peut pas passer à « %s ».',
                $this->statut->getLabel(),
                $nouveau->getLabel(),
            ));
        }

        $quitteLeBrouillon = $this->statut === StatutTournoi::Brouillon && $nouveau !== StatutTournoi::Annule;

        if ($quitteLeBrouillon) {
            $manques = $this->manquesPourOuvrir();

            if ($manques !== []) {
                throw new RegleTournoiEnfreinte('Le tournoi n\'est pas prêt : son format doit être complet avant de le lancer.', $manques);
            }

            if ($this->format?->aDesPoules() && ! $this->formatDuTableau()->demandeUnRepechage()) {
                $this->choix_repechage = null;
            }

            $this->ouvert_at = now();
        }

        $this->statut = $nouveau;
        $this->save();
    }

    private function empecherLaModificationDuFormatFige(): void
    {
        if (! $this->exists) {
            return;
        }

        $statutInitial = StatutTournoi::from($this->getRawOriginal('statut'));

        if (! $statutInitial->formatModifiable() && $this->isDirty(self::CHAMPS_DU_FORMAT)) {
            throw new RegleTournoiEnfreinte('Le format du tournoi est figé depuis l\'ouverture des inscriptions.');
        }
    }

    private function attribuerUnSlugUnique(): void
    {
        if (filled($this->slug) && ! $this->isDirty(['slug', 'nom'])) {
            return;
        }

        $base = Str::slug($this->slug ?: $this->nom) ?: 'tournoi';
        $slug = $base;
        $suffixe = 2;

        while (static::query()
            ->where('organisation_id', $this->organisation_id)
            ->where('slug', $slug)
            ->when($this->exists, fn (Builder $query) => $query->whereKeyNot($this->getKey()))
            ->exists()) {
            $slug = $base.'-'.$suffixe++;
        }

        $this->slug = $slug;
    }
}
