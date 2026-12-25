<?php

namespace App\Models;

use App\Filament\Equipe\Resources\Equipes\EquipeResource;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Licences\VenteLicences;
use App\Support\Paiements\Payable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Achat de licences par le président d'une équipe (repris de Mondialito Sports). Les licences ne sont créées qu'une
 * fois le paiement confirmé.
 */
class CommandeLicence extends Model implements Payable
{
    use AppartientAOrganisation;

    protected $table = 'commandes_licences';

    /** Statut, montant et quantité ne viennent jamais d'un formulaire. */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['statut' => 'en_attente', 'joueurs' => '[]'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['joueurs' => 'array', 'quantite' => 'integer', 'montant' => 'integer'];
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * @return BelongsTo<Equipe, $this>
     */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class);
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
        return $this->quantite.' licence'.($this->quantite > 1 ? 's' : '').($this->joueurs === [] ? ' à attribuer' : '')
            .' · '.($this->equipe?->nom ?? 'équipe supprimée').($this->tournoi ? ' ('.$this->tournoi->nom.')' : '');
    }

    public function motifNonPayable(): ?string
    {
        return match (true) {
            $this->statut !== 'en_attente' => 'Cette commande est close.',
            ! $this->equipe?->estEnLice() => 'Cette équipe n’est plus en lice : annulez cette commande.',
            default => null,
        };
    }

    public function motifNonAnnulable(): ?string
    {
        return match ($this->statut) {
            'en_attente' => null,
            'payee' => 'Ces licences sont déjà payées.',
            default => 'Cette commande est close.',
        };
    }

    public function apresPaiementValide(Paiement $paiement): void
    {
        VenteLicences::emettre($this);
    }

    public function apresAnnulation(Paiement $paiement): void
    {
        static::query()->whereKey($this->id)->where('statut', 'en_attente')->update(['statut' => 'annulee']);
    }

    public function suiviPaiement(): array
    {
        return [
            'attente' => 'Payez pour activer vos licences.',
            'confirme' => $this->joueurs === [] ? 'Vos licences sont prêtes : attribuez-les à vos joueurs dans l’effectif de votre équipe.' : 'Les licences de vos joueurs sont actives, et leurs QR codes sont dans votre boîte e-mail.',
            'libelle' => 'Mon équipe',
            'url' => $this->equipe ? EquipeResource::getUrl('view', ['record' => $this->equipe], panel: 'equipe', tenant: $this->organisation) : EquipeResource::getUrl('index', panel: 'equipe', tenant: $this->organisation),
        ];
    }
}
