<?php

namespace App\Models;

use App\Filament\Organisateur\Pages\ControleDesEntrees;
use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Billet nominatif (repris de Mondialito Sports : Ticket) : un billet = une entrée. Le code est secret, il n'apparaît
 * que dans le QR code.
 */
class Billet extends Model
{
    use AppartientAOrganisation;

    public const STATUTS = ['valide' => 'Valide', 'utilise' => 'Déjà utilisé', 'annule' => 'Annulé'];

    protected $guarded = ['*'];

    protected $hidden = ['code'];

    /** @var array<string, mixed> */
    protected $attributes = ['statut' => 'valide'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['utilise_at' => 'datetime'];
    }

    /**
     * Numéro inscrit sous le QR code : B-7K3P9Q.
     */
    public static function nouveauNumero(): string
    {
        do {
            $numero = 'B-'.strtr(strtoupper(Str::random(6)), ['0' => '7', 'O' => 'P', 'I' => 'K', '1' => '9', 'L' => 'M']);
        } while (static::query()->withoutGlobalScopes()->where('numero', $numero)->exists());

        return $numero;
    }

    /**
     * @return BelongsTo<CommandeBillet, $this>
     */
    public function commande(): BelongsTo
    {
        return $this->belongsTo(CommandeBillet::class, 'commande_billet_id');
    }

    /**
     * @return BelongsTo<OffreBillet, $this>
     */
    public function offre(): BelongsTo
    {
        return $this->belongsTo(OffreBillet::class, 'offre_billet_id');
    }

    /**
     * Adresse contenue dans le QR code : lue aussi par l'appareil photo du téléphone d'un contrôleur connecté.
     */
    public function lienControle(): string
    {
        return ControleDesEntrees::getUrl(['billet' => $this->code], panel: 'organisateur', tenant: $this->organisation);
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }
}
