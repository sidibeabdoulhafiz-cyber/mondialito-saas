<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Facture mensuelle d'un organisateur : son abonnement et la commission de ses ventes. Rien ne vient d'un formulaire,
 * tout passe par App\Support\Facturation\Facturation.
 */
class Facture extends Model
{
    use AppartientAOrganisation, HasUlids;

    public const STATUTS = ['a_payer' => 'À payer', 'payee' => 'Payée', 'annulee' => 'Annulée'];

    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['statut' => 'a_payer'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['mois' => 'date', 'echeance' => 'date', 'total' => 'integer', 'relancee_at' => 'datetime', 'declaree_at' => 'datetime', 'payee_at' => 'datetime'];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function estEnRetard(): bool
    {
        return $this->statut === 'a_payer' && $this->echeance->isBefore(today());
    }

    /**
     * Jour où la gestion se ferme si la facture reste impayée.
     */
    public function suspensionLe(): CarbonInterface
    {
        return $this->echeance->copy()->addDays(config('facturation.grace_jours') + 1);
    }

    public function libelleStatut(): string
    {
        return match (true) {
            $this->statut === 'a_payer' && $this->declaree_at !== null => 'Paiement déclaré, à confirmer',
            $this->estEnRetard() => 'En retard',
            default => self::STATUTS[$this->statut],
        };
    }

    public function couleurStatut(): string
    {
        return match (true) {
            $this->statut === 'payee' => 'success',
            $this->statut === 'annulee' => 'gray',
            $this->estEnRetard() => 'danger',
            default => 'warning',
        };
    }

    /**
     * @return HasMany<FactureLigne, $this>
     */
    public function lignes(): HasMany
    {
        return $this->hasMany(FactureLigne::class)->orderBy('id');
    }
}
