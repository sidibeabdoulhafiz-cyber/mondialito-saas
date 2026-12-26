<?php

namespace App\Models;

use App\Enums\StatutPaiement;
use App\Filament\Equipe\Pages\MonEspace;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Paiements\Payable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Paiement en ligne d'un achat (repris de Mondialito Sports). Rien ne vient d'un formulaire : le statut ne change que
 * par App\Support\Paiements\Paiements.
 *
 * @property-read (Model&Payable)|null $payable
 */
class Paiement extends Model
{
    use AppartientAOrganisation;

    public const OBJETS = ['billets' => 'Billetterie', 'votes' => 'Votes', 'licences' => 'Licences', 'inscriptions' => 'Inscriptions'];

    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['statut' => 'en_attente', 'est_test' => false, 'est_tardif' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['statut' => StatutPaiement::class, 'montant' => 'integer', 'est_test' => 'boolean', 'est_tardif' => 'boolean',
            'paye_at' => 'datetime', 'recu_le' => 'datetime', 'soumis_at' => 'datetime', 'verifie_at' => 'datetime'];
    }

    /**
     * Le client peut encore payer, ou envoyer un reçu corrigé.
     */
    public function attendLeClient(): bool
    {
        return in_array($this->statut, StatutPaiement::aPayer(), true);
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /**
     * Référence lisible au téléphone : P-7K3P9QXA.
     */
    public static function nouvelleReference(): string
    {
        do {
            $reference = 'P-'.strtr(strtoupper(Str::random(8)), ['0' => '7', 'O' => 'P', 'I' => 'K', '1' => '9', 'L' => 'M']);
        } while (static::query()->withoutGlobalScopes()->where('reference', $reference)->exists());

        return $reference;
    }

    public static function francs(int $montant): string
    {
        return number_format($montant, 0, ',', ' ').' F CFA';
    }

    public function montantAffiche(): string
    {
        return self::francs($this->montant);
    }

    /**
     * Libellé de l'achat, même s'il a été supprimé depuis (inscription retirée).
     */
    public function libelle(): string
    {
        return $this->payable?->libellePaiement() ?? self::OBJETS[$this->objet].' : achat retiré';
    }

    /**
     * @return array{attente: string, confirme: string, annulation?: string, libelle: string, url: string}
     */
    public function suivi(): array
    {
        return $this->payable?->suiviPaiement() ?? ['attente' => '', 'confirme' => '', 'libelle' => 'Mon espace', 'url' => MonEspace::getUrl(panel: 'equipe', tenant: $this->organisation)];
    }

    /**
     * Acheteur : son compte, ou les coordonnées données avec l'achat.
     */
    public function nomDuClient(): string
    {
        return (string) ($this->user?->name ?? $this->payable?->client_nom ?? 'Client');
    }

    public function emailDuClient(): ?string
    {
        return $this->user?->email ?? $this->payable?->client_email;
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verificateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifie_par');
    }

    /**
     * @return HasMany<Ecriture, $this>
     */
    public function ecritures(): HasMany
    {
        return $this->hasMany(Ecriture::class);
    }
}
