<?php

namespace App\Models;

use App\Enums\StatutEquipe;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Carrieres\Carrieres;
use Database\Factories\EquipeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Inscription d'une équipe à un tournoi, envoyée par son président et validée par l'organisation.
 */
#[Fillable(['nom', 'ville', 'telephone', 'entraineur'])]
class Equipe extends Model
{
    /** @use HasFactory<EquipeFactory> */
    use AppartientAOrganisation, HasFactory, HasUlids;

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
            'statut' => StatutEquipe::class,
            'decision_at' => 'datetime',
            'deverrouillage_demande_at' => 'datetime',
            'deverrouille_jusqu_au' => 'datetime',
        ];
    }

    /**
     * Le tournoi de l'équipe est fermé : ni « inscriptions ouvertes » ni « en cours » (brouillon, terminé, annulé).
     */
    public function tournoiFerme(): bool
    {
        return ! in_array($this->tournoi->statut, [StatutTournoi::Ouvert, StatutTournoi::EnCours], true);
    }

    /**
     * Modification exceptionnelle accordée par l'organisation, encore valable.
     */
    public function estDeverrouillee(): bool
    {
        return $this->deverrouille_jusqu_au !== null && $this->deverrouille_jusqu_au->isFuture();
    }

    /**
     * Effectif verrouillé pour le président : tournoi fermé, sans autorisation exceptionnelle en cours.
     */
    public function estVerrouillee(): bool
    {
        return $this->tournoiFerme() && ! $this->estDeverrouillee();
    }

    protected static function booted(): void
    {
        // Club commun à toute la plateforme (repris de Mondialito Sports).
        static::saved(function (Equipe $equipe): void {
            if (! $equipe->club_id || $equipe->wasChanged(['nom', 'president_id'])) {
                Carrieres::rattacherClub($equipe);
            }

            if ($equipe->wasChanged('entraineur') || (filled($equipe->entraineur) && ! $equipe->entraineur_id)) {
                Carrieres::rattacherEntraineur($equipe);
            }
        });
    }

    /**
     * Fiche de carrière de l'entraîneur (le nom saisi reste dans « entraineur »).
     *
     * @return BelongsTo<Entraineur, $this>
     */
    public function ficheEntraineur(): BelongsTo
    {
        return $this->belongsTo(Entraineur::class, 'entraineur_id');
    }

    /**
     * @return BelongsTo<Club, $this>
     */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * @return BelongsTo<Poule, $this>
     */
    public function poule(): BelongsTo
    {
        return $this->belongsTo(Poule::class);
    }

    /**
     * @return HasMany<Joueur, $this>
     */
    public function joueurs(): HasMany
    {
        return $this->hasMany(Joueur::class);
    }

    /**
     * L'équipe est encore en lice : inscrite ou en attente, ni refusée ni disqualifiée.
     * L'élimination sur le terrain comptera avec les matchs.
     */
    public function estEnLice(): bool
    {
        return $this->statut->occupeUnePlace();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function president(): BelongsTo
    {
        return $this->belongsTo(User::class, 'president_id');
    }

    /**
     * Décision de l'organisation sur l'inscription.
     *
     * @throws RegleTournoiEnfreinte
     */
    public function changerStatut(StatutEquipe $nouveau, ?string $motif = null): void
    {
        if (in_array($this->tournoi->statut, [StatutTournoi::Termine, StatutTournoi::Annule], true)) {
            throw new RegleTournoiEnfreinte('Le tournoi est '.mb_strtolower($this->tournoi->statut->getLabel()).' : les inscriptions ne changent plus.');
        }

        if (! $this->statut->peutPasserA($nouveau)) {
            throw new RegleTournoiEnfreinte('Une équipe '.mb_strtolower($this->statut->getLabel()).' ne peut pas passer à « '.$nouveau->getLabel().' ».');
        }

        if ($nouveau === StatutEquipe::Inscrite && ! $this->statut->occupeUnePlace() && $this->tournoi->placesRestantes() === 0) {
            throw new RegleTournoiEnfreinte('Le tournoi est complet : '.$this->tournoi->max_equipes.' équipes au maximum.');
        }

        $aDesMatchs = $this->aDesMatchs();

        if ($aDesMatchs && in_array($nouveau, [StatutEquipe::Refusee, StatutEquipe::EnAttente], true)) {
            throw new RegleTournoiEnfreinte('L’équipe a déjà des matchs au calendrier : disqualifiez-la, ou supprimez d’abord les matchs de poule.');
        }

        $this->statut = $nouveau;
        $this->motif_refus = $nouveau === StatutEquipe::Refusee ? $motif : null;
        $this->decision_at = $nouveau === StatutEquipe::EnAttente ? null : now();

        // Une équipe qui n'est plus inscrite quitte sa poule ; une équipe disqualifiée qui a des matchs y reste
        // (ses matchs joués comptent toujours).
        if ($nouveau !== StatutEquipe::Inscrite && ! $aDesMatchs) {
            $this->poule_id = null;
        }

        $this->save();
        JournalAction::noter((int) $this->organisation_id, 'equipe', $this->nom.' : '.mb_strtolower($nouveau->getLabel()).($motif ? ' ('.$motif.')' : ''));
    }

    public function aDesMatchs(): bool
    {
        return Rencontre::query()
            ->where(fn ($query) => $query->where('equipe_domicile_id', $this->getKey())->orWhere('equipe_exterieur_id', $this->getKey()))
            ->exists();
    }

    /**
     * Pourquoi le président ne peut plus retirer lui-même cette inscription (null : il le peut).
     */
    public function motifNonAnnulable(): ?string
    {
        return match (true) {
            $this->statut === StatutEquipe::Inscrite => 'L’équipe est déjà inscrite : contactez l’organisation pour la retirer.',
            $this->statut === StatutEquipe::Refusee => 'Cette inscription a déjà été refusée.',
            $this->statut === StatutEquipe::Disqualifiee => 'Cette équipe a été disqualifiée.',
            CommandeLicence::query()->where('equipe_id', $this->id)->where('statut', '!=', 'annulee')->exists() => 'Cette équipe a acheté des licences : son inscription ne se supprime plus.',
            ! in_array($this->tournoi->statut, [StatutTournoi::Brouillon, StatutTournoi::Ouvert], true) => 'Le tournoi a déjà commencé.',
            default => null,
        };
    }

    /**
     * Le président retire son inscription avant sa validation : la place et le nom sont libérés.
     *
     * @throws RegleTournoiEnfreinte
     */
    public function annuler(): void
    {
        if ($motif = $this->motifNonAnnulable()) {
            throw new RegleTournoiEnfreinte($motif);
        }

        $this->delete();
    }
}
