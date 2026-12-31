<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use App\Support\OrganisationCourante;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

/**
 * Journal des actions sensibles (cahier des charges : résultat modifié, joueur retiré, rôle changé…), consultable par
 * l'organisation. On n'y fait qu'ajouter. Les personnes y sont liées par leur compte, jamais par leur nom recopié.
 */
#[Fillable(['organisation_id', 'user_id', 'cible_id', 'action', 'details'])]
class JournalAction extends Model
{
    use AppartientAOrganisation;

    public const UPDATED_AT = null;

    public const ACTIONS = [
        'resultat' => 'Résultat modifié', 'joueur' => 'Joueur retiré', 'role' => 'Rôle changé', 'equipe' => 'Équipe',
        'tournoi' => 'Tournoi', 'organisation' => 'Organisation', 'reclamation' => 'Réclamation', 'billetterie' => 'Billetterie',
        'paiement' => 'Paiement', 'assistance' => 'Assistance de la plateforme',
    ];

    protected $table = 'journal_actions';

    protected static function booted(): void
    {
        $refuser = fn () => throw new LogicException('Le journal ne se modifie pas.');
        static::updating($refuser);
        static::deleting($refuser);
    }

    /**
     * Inscrit une action, faite par le compte connecté (aucun : tâche automatique).
     */
    public static function noter(Organisation|int $organisation, string $action, string $details, ?User $cible = null): void
    {
        app(OrganisationCourante::class)->sansFiltre(fn () => static::query()->create([
            'organisation_id' => $organisation instanceof Organisation ? $organisation->id : $organisation,
            'user_id' => auth()->id(),
            'cible_id' => $cible?->id,
            'action' => $action,
            'details' => Str::limit($details, 490),
        ]));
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
    public function cible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cible_id');
    }
}
