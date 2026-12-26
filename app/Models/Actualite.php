<?php

namespace App\Models;

use App\Models\Concerns\ADesImages;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Push\AlertesPush;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Article de l'organisation (repris de Mondialito Sports) : texte en Markdown simple, publication programmable.
 */
#[Fillable(['tournoi_id', 'titre', 'slug', 'resume', 'categorie', 'mots_cles', 'contenu', 'image', 'est_publie', 'a_la_une', 'published_at'])]
class Actualite extends Model
{
    use ADesImages, AppartientAOrganisation;

    private const COLONNES_IMAGES = ['image'];

    /** @var array<string, mixed> */
    protected $attributes = ['est_publie' => true, 'a_la_une' => false];

    public const CATEGORIES = ['Tournois', 'Résultats', 'Portraits', 'Événements', 'Communiqués'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'est_publie' => 'boolean', 'a_la_une' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Actualite $actualite): void {
            // Adresse lisible et unique dans l'organisation : /actualites/finale, /actualites/finale-2…
            $base = Str::slug($actualite->slug ?: $actualite->titre) ?: 'actualite';
            $slug = $base;

            for ($i = 2; static::query()->where('slug', $slug)->when($actualite->exists, fn (Builder $query) => $query->whereKeyNot($actualite->getKey()))->exists(); $i++) {
                $slug = $base.'-'.$i;
            }

            $actualite->slug = $slug;
            $actualite->user_id ??= auth()->id();
            $actualite->mots_cles = static::normaliserMotsCles($actualite->mots_cles);

            if ($actualite->est_publie && ! $actualite->published_at) {
                $actualite->published_at = now();
            }
        });

        static::saved(fn (Actualite $actualite) => AlertesPush::actualite($actualite));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * Publiées, et dont la date de publication est passée.
     */
    public function scopePubliees(Builder $query): void
    {
        $query->where('est_publie', true)->where(fn (Builder $query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /**
     * Texte converti en HTML sûr : le HTML saisi et les liens « javascript: » sont neutralisés.
     */
    public function contenuHtml(): string
    {
        return (string) Str::markdown((string) $this->contenu, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);
    }

    /**
     * Description courte : le résumé, sinon le début du texte.
     */
    public function extrait(): string
    {
        $base = $this->resume ?: strip_tags(Str::markdown((string) $this->contenu, ['html_input' => 'strip']));

        return Str::limit(trim((string) preg_replace('/\s+/', ' ', $base)), 158, '…');
    }

    /**
     * Mots-clés par adresse de leur page « sujet » : ['finale-2026' => 'Finale 2026'].
     *
     * @return array<string, string>
     */
    public function sujets(): array
    {
        return collect(explode(',', (string) $this->mots_cles))->map(fn (string $mot): string => trim($mot))->filter()
            ->mapWithKeys(fn (string $mot): array => [Str::slug($mot) => $mot])->reject(fn (string $mot, string $sujet): bool => $sujet === '')->all();
    }

    public static function normaliserMotsCles(?string $mots): ?string
    {
        $liste = collect(preg_split('/[,;\n]+/', (string) $mots))
            ->map(fn (string $mot): string => trim((string) preg_replace('/\s+/', ' ', $mot)))
            ->filter(fn (string $mot): bool => mb_strlen($mot) >= 2)
            ->unique(fn (string $mot): string => Str::slug($mot))
            ->take(10);

        return $liste->isEmpty() ? null : $liste->implode(', ');
    }
}
