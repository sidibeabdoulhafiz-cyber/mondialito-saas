<?php

namespace App\Models;

use App\Filament\Equipe\Pages\Votes;
use App\Models\Concerns\AchatSansCompte;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Paiements\Payable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Voix d'un compte pour un candidat (repris de Mondialito Sports). Rien ne se remplit depuis un formulaire.
 * Une voix payante ne compte qu'une fois son paiement confirmé.
 */
class VoteParticipation extends Model implements Payable
{
    use AchatSansCompte, AppartientAOrganisation;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['voix' => 'integer'];
    }

    /**
     * @return BelongsTo<Vote, $this>
     */
    public function vote(): BelongsTo
    {
        return $this->belongsTo(Vote::class);
    }

    /**
     * @return BelongsTo<VoteCandidat, $this>
     */
    public function candidat(): BelongsTo
    {
        return $this->belongsTo(VoteCandidat::class, 'vote_candidat_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphMany<Paiement, $this>
     */
    public function paiements(): MorphMany
    {
        return $this->morphMany(Paiement::class, 'payable');
    }

    public function libellePaiement(): string
    {
        return $this->voix.' voix pour '.$this->candidat->nom.' · '.$this->vote->titre;
    }

    public function motifNonPayable(): ?string
    {
        return match (true) {
            $this->statut !== 'en_attente' => 'Cet achat est clos.',
            ! $this->vote->estOuvert() => 'Le vote est clos : ces voix ne peuvent plus être payées.',
            default => null,
        };
    }

    public function motifNonAnnulable(): ?string
    {
        return $this->statut === 'en_attente' ? null : 'Ces voix sont déjà comptées ou annulées.';
    }

    public function apresPaiementValide(Paiement $paiement): void
    {
        static::query()->whereKey($this->id)->where('statut', 'en_attente')->update(['statut' => 'comptee']);
    }

    public function apresAnnulation(Paiement $paiement): void
    {
        static::query()->whereKey($this->id)->where('statut', 'en_attente')->update(['statut' => 'annulee']);
    }

    public function suiviPaiement(): array
    {
        return [
            'attente' => 'Vos voix seront comptées dès que le paiement est confirmé, avant la clôture du vote.',
            'confirme' => 'Merci ! Vos voix pour '.$this->candidat->nom.' sont comptées.',
            'libelle' => 'Retour aux votes',
            'url' => $this->user_id === null ? route('organisation.vote', ['organisation' => $this->organisation->slug, 'vote' => $this->vote->slug]) : Votes::getUrl(panel: 'equipe', tenant: $this->organisation),
        ];
    }
}
