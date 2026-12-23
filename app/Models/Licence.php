<?php

namespace App\Models;

use App\Enums\StatutEquipe;
use App\Enums\StatutLicence;
use App\Models\Concerns\AppartientAOrganisation;
use Database\Factories\LicenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Licence d'un joueur pour un tournoi (reprise de Mondialito Sports). Chaque équipe inscrite reçoit
 * « licences_gratuites » licences offertes ; son président peut en acheter d'autres (App\Support\Licences\VenteLicences).
 */
#[Fillable(['joueur_id', 'equipe_id', 'tournoi_id', 'est_gratuit', 'statut', 'numero_licence', 'expire_at'])]
class Licence extends Model
{
    /** @use HasFactory<LicenceFactory> */
    use AppartientAOrganisation, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutLicence::class,
            'expire_at' => 'date',
            'est_gratuit' => 'boolean',
        ];
    }

    /**
     * Numéro lisible et non devinable : MS-2026-7K3P9.
     */
    public static function nouveauNumero(?int $annee = null): string
    {
        do {
            $numero = 'MS-'.($annee ?? now()->year).'-'.strtr(strtoupper(Str::random(5)), ['0' => '7', 'O' => 'P', 'I' => 'K', '1' => '9', 'L' => 'M']);
        } while (static::query()->withoutGlobalScopes()->where('numero_licence', $numero)->exists());

        return $numero;
    }

    /**
     * Licences offertes : chaque équipe inscrite reçoit ses licences gratuites (joueurs actifs, dans l'ordre
     * d'inscription). Retourne le nombre de licences créées.
     */
    public static function genererPourTournoi(Tournoi $tournoi): int
    {
        $creees = 0;

        foreach (Equipe::query()->where('tournoi_id', $tournoi->id)->where('statut', StatutEquipe::Inscrite)->get() as $equipe) {
            $creees += static::offrirAEquipe($equipe, $tournoi);
        }

        return $creees;
    }

    /**
     * Licences gratuites encore disponibles pour une équipe (null = sans limite).
     */
    public static function gratuitesRestantes(Equipe $equipe, Tournoi $tournoi): ?int
    {
        if ($tournoi->licences_gratuites === null) {
            return null;
        }

        $utilisees = static::query()->where('tournoi_id', $tournoi->id)->where('equipe_id', $equipe->id)->where('est_gratuit', true)->count();

        return max(0, (int) $tournoi->licences_gratuites - $utilisees);
    }

    /**
     * Licences payantes encore achetables par l'équipe : le plafond du tournoi moins celles déjà achetées et celles
     * d'une commande en attente (null = pas de plafond).
     */
    public static function payantesRestantes(Equipe $equipe, Tournoi $tournoi): ?int
    {
        if ($tournoi->licences_supplementaires_max === null) {
            return null;
        }

        $achetees = max(static::payantesEmises($equipe, $tournoi), static::commandees($equipe, $tournoi, 'payee'));

        return max(0, (int) $tournoi->licences_supplementaires_max - $achetees - static::commandees($equipe, $tournoi, 'en_attente'));
    }

    /**
     * Licences achetées d'avance et pas encore attribuées. Une licence retirée ou expirée ne revient pas en réserve.
     */
    public static function reserve(Equipe $equipe, Tournoi $tournoi): int
    {
        return max(0, static::commandees($equipe, $tournoi, 'payee') - static::payantesEmises($equipe, $tournoi));
    }

    private static function payantesEmises(Equipe $equipe, Tournoi $tournoi): int
    {
        return static::query()->where('tournoi_id', $tournoi->id)->where('equipe_id', $equipe->id)->where('est_gratuit', false)->count();
    }

    private static function commandees(Equipe $equipe, Tournoi $tournoi, string $statut): int
    {
        return (int) CommandeLicence::query()->where('equipe_id', $equipe->id)->where('tournoi_id', $tournoi->id)->where('statut', $statut)->sum('quantite');
    }

    /**
     * Donne une licence à un joueur sans licence : une offerte s'il en reste, sinon une de la réserve (déjà payée).
     * Retourne la licence (déjà là ou créée), ou null s'il n'y a plus ni offerte ni réserve.
     */
    public static function attribuer(Equipe $equipe, Tournoi $tournoi, Joueur $joueur): ?self
    {
        abort_unless((int) $joueur->equipe_id === (int) $equipe->id && (int) $equipe->tournoi_id === (int) $tournoi->id, 403);

        return DB::transaction(function () use ($equipe, $tournoi, $joueur): ?self {
            Equipe::query()->whereKey($equipe->id)->lockForUpdate()->first();   // deux clics : une seule licence

            if ($licence = static::query()->where('tournoi_id', $tournoi->id)->where('joueur_id', $joueur->id)->first()) {
                return $licence;
            }

            $gratuites = static::gratuitesRestantes($equipe, $tournoi);

            if ($gratuites === null || $gratuites > 0) {
                return static::creerPour($equipe, $tournoi, $joueur->id);
            }

            return static::reserve($equipe, $tournoi) > 0 ? static::creerPour($equipe, $tournoi, $joueur->id, estGratuit: false) : null;
        });
    }

    /**
     * Donne les licences gratuites restantes aux joueurs actifs sans licence (limités à $joueurIds si fourni).
     *
     * @param  list<int>|null  $joueurIds
     */
    public static function offrirAEquipe(Equipe $equipe, Tournoi $tournoi, ?array $joueurIds = null): int
    {
        $restantes = static::gratuitesRestantes($equipe, $tournoi);
        $deja = static::query()->where('tournoi_id', $tournoi->id)->pluck('joueur_id')->all();
        $joueurs = Joueur::query()->where('equipe_id', $equipe->id)->actifs()
            ->whereNotIn('id', $deja)
            ->when($joueurIds !== null, fn ($query) => $query->whereIn('id', $joueurIds))
            ->orderBy('id')
            ->when($restantes !== null, fn ($query) => $query->limit($restantes))
            ->pluck('id');

        foreach ($joueurs as $joueurId) {
            static::creerPour($equipe, $tournoi, $joueurId);
        }

        return $joueurs->count();
    }

    public static function creerPour(Equipe $equipe, Tournoi $tournoi, int $joueurId, bool $estGratuit = true): self
    {
        return static::query()->create([
            'joueur_id' => $joueurId,
            'equipe_id' => $equipe->id,
            'tournoi_id' => $tournoi->id,
            'est_gratuit' => $estGratuit,
            'statut' => StatutLicence::Active,
            'numero_licence' => static::nouveauNumero($tournoi->date_debut?->year),
            'expire_at' => $tournoi->date_fin,
        ]);
    }

    /**
     * Valide : active et pas encore expirée.
     */
    public function estValide(): bool
    {
        return $this->statut === StatutLicence::Active && (! $this->expire_at || ! $this->expire_at->endOfDay()->isPast());
    }

    /**
     * @return BelongsTo<Joueur, $this>
     */
    public function joueur(): BelongsTo
    {
        return $this->belongsTo(Joueur::class);
    }

    /**
     * @return BelongsTo<Equipe, $this>
     */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class);
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }
}
