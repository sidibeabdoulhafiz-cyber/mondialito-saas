<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Un navigateur abonné aux alertes d'une organisation (repris de Mondialito Sports), visiteur ou compte connecté.
 * Rien ne se remplit depuis un formulaire : les clés viennent du navigateur.
 */
class AbonnementPush extends Model
{
    use AppartientAOrganisation;

    protected $table = 'abonnements_push';

    /**
     * Sujets que le visiteur peut choisir.
     */
    public const THEMES = [
        'actualites' => 'Nouveaux articles',
        'matchs' => 'Matchs : coup d’envoi et score final',
        'tournois' => 'Tournois : inscriptions ouvertes',
        'annonces' => 'Messages de l’organisation',
    ];

    /**
     * Sujets proposés : sans les articles quand la rubrique « Actualités » est fermée.
     *
     * @return array<string, string>
     */
    public static function themes(): array
    {
        return config('app.actualites') ? self::THEMES : array_diff_key(self::THEMES, ['actualites' => '']);
    }

    /** @var list<string> */
    protected $hidden = ['endpoint', 'cle_p256dh', 'cle_auth'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['themes' => 'array', 'dernier_envoi_at' => 'datetime', 'echecs' => 'integer'];
    }

    public static function hacher(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    public static function parEndpoint(string $endpoint): ?self
    {
        return static::query()->where('endpoint_hash', static::hacher($endpoint))->first();
    }

    /**
     * Tournois suivis : buts, cartons, coup d'envoi et fin des matchs.
     *
     * @return BelongsToMany<Tournoi, $this>
     */
    public function tournoisSuivis(): BelongsToMany
    {
        return $this->belongsToMany(Tournoi::class, 'suivis_tournois')->withTimestamps();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeSurTheme(Builder $query, string $theme): void
    {
        $query->whereJsonContains('themes', $theme);
    }

    /**
     * Nom lisible du navigateur à partir de l'en-tête User-Agent.
     */
    public static function decrireNavigateur(?string $agent): string
    {
        $agent = (string) $agent;
        $navigateur = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Navigateur',
        };
        $systeme = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iPhone/iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $systeme ? $navigateur.' · '.$systeme : $navigateur;
    }
}
