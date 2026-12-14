<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal d'un match (repris de Mondialito Sports : EvenementMatch) : chaque action avec son auteur et son heure.
 * Les lignes ne sont jamais modifiées ni supprimées.
 */
class EvenementRencontre extends Model
{
    use AppartientAOrganisation;

    protected $table = 'evenements_rencontre';

    public const LIBELLES = [
        'debut' => 'Coup d’envoi', 'fin' => 'Fin du match', 'but' => 'But', 'carton' => 'Carton',
        'correction' => 'Correction', 'forfait' => 'Forfait', 'remise' => 'Remis à venir',
        'validation' => 'Feuille validée', 'reouverture' => 'Feuille rouverte',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['minute' => 'integer'];
    }

    public function libelle(): string
    {
        return self::LIBELLES[$this->type] ?? ucfirst($this->type);
    }

    /**
     * Ajoute une ligne au journal ; l'auteur est l'utilisateur connecté s'il n'est pas donné.
     *
     * @param  array{equipe_id?: ?int, joueur_id?: ?int, minute?: ?int, details?: ?string, motif?: ?string}  $infos
     */
    public static function noter(Rencontre $rencontre, string $type, array $infos = [], ?User $auteur = null): self
    {
        $evenement = new self;
        $evenement->rencontre()->associate($rencontre);
        $evenement->forceFill([
            'type' => $type,
            'equipe_id' => $infos['equipe_id'] ?? null,
            'joueur_id' => $infos['joueur_id'] ?? null,
            'minute' => $infos['minute'] ?? null,
            'details' => isset($infos['details']) ? mb_substr($infos['details'], 0, 500) : null,
            'motif' => isset($infos['motif']) ? mb_substr($infos['motif'], 0, 250) : null,
            'auteur_id' => ($auteur ?? auth()->user())?->getKey(),
        ])->save();

        return $evenement;
    }

    /**
     * @return BelongsTo<Rencontre, $this>
     */
    public function rencontre(): BelongsTo
    {
        return $this->belongsTo(Rencontre::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /**
     * @return BelongsTo<Joueur, $this>
     */
    public function joueur(): BelongsTo
    {
        return $this->belongsTo(Joueur::class);
    }
}
