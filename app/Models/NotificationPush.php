<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Historique des alertes envoyées (repris de Mondialito Sports), à la main ou automatiquement, et leur résultat.
 */
#[Fillable(['titre', 'corps', 'url', 'cible', 'theme', 'cible_tournoi_id', 'declencheur', 'source_type', 'source_id', 'envoye_par'])]
class NotificationPush extends Model
{
    use AppartientAOrganisation;

    protected $table = 'notifications_push';

    public const CIBLES = [
        'tous' => 'Tous les abonnés',
        'theme' => 'Abonnés à un sujet',
        'tournoi' => 'Qui suit un tournoi',
    ];

    public const DECLENCHEURS = [
        'manuel' => 'Envoi manuel',
        'actualite_publiee' => 'Article publié',
        'match_commence' => 'Coup d’envoi',
        'but' => 'But',
        'carton' => 'Carton',
        'match_termine' => 'Score final',
        'inscriptions_ouvertes' => 'Inscriptions ouvertes',
    ];

    public const STATUTS = [
        'en_attente' => 'En cours d’envoi',
        'envoyee' => 'Envoyée',
        'partielle' => 'Envoyée en partie',
        'echec' => 'Échec',
        'sans_destinataire' => 'Aucun destinataire',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['envoyee_at' => 'datetime'];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'envoye_par');
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function cibleTournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class, 'cible_tournoi_id');
    }

    /**
     * Abonnements visés ; pour un tournoi : ceux qui le suivent, plus les abonnés du sujet s'il y en a un.
     *
     * @return Builder<AbonnementPush>
     */
    public function destinataires(): Builder
    {
        return match ($this->cible) {
            'theme' => AbonnementPush::query()->surTheme((string) $this->theme),
            'tournoi' => AbonnementPush::query()->where(fn (Builder $query) => $query
                ->whereHas('tournoisSuivis', fn (Builder $tournois) => $tournois->whereKey($this->cible_tournoi_id))
                ->when($this->theme, fn (Builder $query) => $query->orWhereJsonContains('themes', $this->theme))),
            default => AbonnementPush::query(),
        };
    }

    public function libelleCible(): string
    {
        return match ($this->cible) {
            'theme' => 'Sujet : '.(AbonnementPush::THEMES[$this->theme] ?? $this->theme),
            'tournoi' => 'Suivi du tournoi'.($this->cibleTournoi ? ' '.$this->cibleTournoi->nom : ''),
            default => 'Tous les abonnés',
        };
    }

    /**
     * Durée de garde par le service d'alertes pour un téléphone hors connexion, et priorité. Direct : 3 h ;
     * score final : 2 jours ; le reste : 4 semaines.
     *
     * @return array{TTL: int, urgency: string}
     */
    public function optionsEnvoi(): array
    {
        return match ($this->declencheur) {
            'match_commence', 'but', 'carton' => ['TTL' => 3 * 3600, 'urgency' => 'high'],
            'match_termine' => ['TTL' => 2 * 86400, 'urgency' => 'high'],
            default => ['TTL' => 28 * 86400, 'urgency' => 'high'],
        };
    }

    /**
     * Contenu reçu par le service worker.
     *
     * @return array<string, string>
     */
    public function chargeUtile(): array
    {
        return array_filter([
            'titre' => $this->titre,
            'corps' => $this->corps,
            'url' => $this->url ?: '/',
            'tag' => 'alerte-'.$this->id,
        ]);
    }
}
