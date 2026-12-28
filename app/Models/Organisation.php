<?php

namespace App\Models;

use App\Enums\Fonction;
use App\Enums\NiveauOrganisation;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Support\Marque;
use Database\Factories\OrganisationFactory;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

/**
 * Espace isolé d'un organisateur de tournois.
 *
 * Elle n'est pas elle-même filtrée par organisation : c'est elle qui sert de filtre aux données métier.
 */
#[Fillable(['nom', 'slug', 'statut', 'email', 'telephone', 'logo', 'couleur', 'decor_noel', 'decor_nouvel_an', 'ville', 'presentation', 'dans_annuaire', 'reseaux'])]
class Organisation extends Model implements HasName
{
    /** @use HasFactory<OrganisationFactory> */
    use HasFactory, HasUlids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['decor_noel' => 'auto', 'decor_nouvel_an' => 'auto', 'niveau' => 'basique', 'dans_annuaire' => true];

    /**
     * Sous-domaines réservés à la plateforme.
     *
     * @var list<string>
     */
    public const SLUGS_RESERVES = [
        'www', 'app', 'api', 'admin', 'plateforme', 'organisateur', 'mail', 'smtp',
        'demo', 'staging', 'preprod', 'test', 'support', 'aide', 'static', 'cdn',
    ];

    /** Réseaux sociaux montrés au pied des pages publiques (repris de Mondialito Sports). */
    public const RESEAUX = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'x' => 'X (Twitter)'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    protected static function booted(): void
    {
        static::creating(function (Organisation $organisation): void {
            $organisation->code_parrainage ??= Str::lower(Str::random(10));
        });

        // Changement de forfait : les drapeaux Pennant de l'organisation se recalculent.
        static::saved(function (Organisation $organisation): void {
            if ($organisation->wasChanged('forfait_id')) {
                Feature::for($organisation)->forget(array_map(fn (Fonction $fonction): string => $fonction->drapeau(), Fonction::cases()));
            }
        });
    }

    /**
     * Forfait de l'organisation. Sans forfait attribué (organisations pilotes), rien n'est limité.
     *
     * @return BelongsTo<Forfait, $this>
     */
    public function forfait(): BelongsTo
    {
        return $this->belongsTo(Forfait::class);
    }

    /**
     * La fonction est-elle ouverte à l'organisation (drapeau Pennant, tiré de son forfait) ?
     */
    public function aLaFonction(Fonction $fonction): bool
    {
        return Feature::for($this)->active($fonction->drapeau());
    }

    /**
     * Message pour une fonction fermée par le forfait.
     */
    public function messageFonctionFermee(Fonction $fonction): string
    {
        return '« '.$fonction->libelle().' » n’est pas compris dans le forfait '.($this->forfait?->nom ?? '').'. Contactez la plateforme pour changer de forfait.';
    }

    /**
     * Mention « Propulsé par » sur l'espace public, sauf forfait en marque blanche.
     */
    public function afficheLaMentionPlateforme(): bool
    {
        return $this->forfait === null || $this->forfait->mention_plateforme;
    }

    /**
     * Pose le logo de l'organisation et en tire sa couleur : son espace prend alors les couleurs de son logo.
     * Le chemin est celui du fichier sur le disque public.
     */
    public function definirLogo(?string $chemin): void
    {
        $this->logo = $chemin;
        $this->couleur = $chemin ? Marque::couleurDominante(Storage::disk('public')->path($chemin)) : null;
        $this->save();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutOrganisation::class,
            'valide_at' => 'datetime',
            'suspendu_at' => 'datetime',
            'niveau' => NiveauOrganisation::class,
            'dans_annuaire' => 'boolean',
            'reseaux' => 'array',
            'domaine_active_at' => 'datetime',
            'acces_refuse_at' => 'datetime',
            'verification_demandee_at' => 'datetime',
            'verifie_at' => 'datetime',
            'demarrage_masque_at' => 'datetime',
            'abonne_at' => 'datetime',
            'abonnement_offert_jusquau' => 'date',
            'suspendue_pour_impaye' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<User, $this, Membre>
     */
    public function membres(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'membres')
            ->using(Membre::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Tournoi, $this>
     */
    public function tournois(): HasMany
    {
        return $this->hasMany(Tournoi::class);
    }

    /**
     * Organisation qui l'a parrainée.
     *
     * @return BelongsTo<Organisation, $this>
     */
    public function parraineePar(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parrainee_par_id');
    }

    /**
     * Organisations qu'elle a parrainées.
     *
     * @return HasMany<Organisation, $this>
     */
    public function filleules(): HasMany
    {
        return $this->hasMany(self::class, 'parrainee_par_id');
    }

    public function ajouterMembre(User $user, RoleOrganisation $role): void
    {
        $this->membres()->syncWithoutDetaching([$user->getKey() => ['role' => $role->value]]);
    }

    public function roleDe(User $user): ?RoleOrganisation
    {
        /** @var Membre|null $membre */
        $membre = Membre::query()
            ->where('organisation_id', $this->getKey())
            ->where('user_id', $user->getKey())
            ->first();

        return $membre?->role;
    }

    /**
     * Un tournoi est-il sorti du brouillon ? L'espace contient alors des inscriptions : la double authentification est due.
     */
    public function aOuvertUnTournoi(): bool
    {
        return Tournoi::query()->withoutGlobalScopes()->where('organisation_id', $this->getKey())->where('statut', '!=', StatutTournoi::Brouillon)->exists();
    }

    public function estVerifiee(): bool
    {
        return $this->niveau === NiveauOrganisation::Verifie;
    }

    public function getFilamentName(): string
    {
        return $this->nom;
    }
}
