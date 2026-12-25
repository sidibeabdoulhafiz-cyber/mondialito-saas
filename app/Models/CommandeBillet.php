<?php

namespace App\Models;

use App\Enums\StatutPaiement;
use App\Filament\Equipe\Pages\MesBillets;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Billetterie\Billetterie;
use App\Support\Paiements\Payable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Commande de billets (reprise de Mondialito Sports). Les billets n'existent qu'une fois le paiement confirmé.
 */
class CommandeBillet extends Model implements Payable
{
    use AppartientAOrganisation, HasUlids;

    public const STATUTS = ['en_attente' => 'En attente de paiement', 'payee' => 'Billets émis', 'annulee' => 'Annulée'];

    /** Une commande pas encore payée garde ses places ce nombre d'heures. */
    public const HEURES_RESERVEES = 24;

    protected $table = 'commandes_billets';

    /** Statut, montant et quantité ne viennent jamais d'un formulaire. */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['statut' => 'en_attente'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantite' => 'integer', 'montant' => 'integer', 'titulaires' => 'array'];
    }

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
     * @return BelongsTo<OffreBillet, $this>
     */
    public function offre(): BelongsTo
    {
        return $this->belongsTo(OffreBillet::class, 'offre_billet_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Billet, $this>
     */
    public function billets(): HasMany
    {
        return $this->hasMany(Billet::class);
    }

    /**
     * @return MorphMany<Paiement, $this>
     */
    public function paiements(): MorphMany
    {
        return $this->morphMany(Paiement::class, 'payable');
    }

    /**
     * Commandes qui prennent des places.
     */
    public function scopeReservantes(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->where('statut', 'payee')
            ->orWhere(fn (Builder $query) => $query->where('statut', 'en_attente')->where(fn (Builder $query) => $query->where('created_at', '>', now()->subHours(self::HEURES_RESERVEES))
                // Reçu envoyé : l'argent est sans doute déjà parti, les places restent gardées.
                ->orWhereHas('paiements', fn (Builder $query) => $query->where('statut', StatutPaiement::EnVerification)))));
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    public function libellePaiement(): string
    {
        return $this->quantite.' billet'.($this->quantite > 1 ? 's' : '').' « '.$this->offre->libelle.' » · '.$this->offre->tournoi->nom;
    }

    public function motifNonPayable(): ?string
    {
        if ($this->statut !== 'en_attente') {
            return 'Cette commande est close.';
        }

        // Réservation dépassée : on la paie encore s'il reste assez de places.
        $restantes = $this->created_at->isAfter(now()->subHours(self::HEURES_RESERVEES)) ? null : $this->offre->placesRestantes();

        return $restantes !== null && $restantes < $this->quantite ? 'Vos places n’étaient réservées que 24 heures et il n’en reste plus assez : annulez cette commande.' : null;
    }

    public function motifNonAnnulable(): ?string
    {
        return $this->statut === 'en_attente' ? null : 'Cette commande est close.';
    }

    public function apresPaiementValide(Paiement $paiement): void
    {
        Billetterie::emettre($this);
    }

    public function apresAnnulation(Paiement $paiement): void
    {
        static::query()->whereKey($this->id)->where('statut', 'en_attente')->update(['statut' => 'annulee']);
    }

    public function suiviPaiement(): array
    {
        return [
            'attente' => 'Vos places sont réservées '.self::HEURES_RESERVEES.' heures. Payez pour recevoir vos billets.',
            'confirme' => 'Vos billets sont dans « Mes billets » et dans votre boîte e-mail.',
            'libelle' => 'Mes billets',
            'url' => MesBillets::getUrl(panel: 'equipe', tenant: $this->organisation),
        ];
    }
}
